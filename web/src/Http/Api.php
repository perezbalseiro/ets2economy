<?php
declare(strict_types=1);

namespace Ets2Economy\Http;

use Ets2Economy\Domain\ClientRelease;
use Ets2Economy\Domain\Dlcs;
use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\Licenses;
use Ets2Economy\Domain\LiveMap;
use Ets2Economy\Domain\Players;
use Ets2Economy\Domain\Trips;
use Ets2Economy\Game\SaveState;
use Ets2Economy\Security\Auth;
use Ets2Economy\Sii\SiiDocument;
use Ets2Economy\Web\I18n;

/**
 * API v1 para la web y el cliente de escritorio. Respuestas en JSON salvo la descarga del guardado.
 */
final class Api
{
    private Ledger $ledger;

    public function __construct(private readonly \PDO $db, private readonly array $cfg)
    {
        $this->ledger = new Ledger($db);
    }

    /** @return array{0:int, 1:array|string, 2?:string} [estado, cuerpo, content-type opcional] */
    public function handle(string $method, string $path, array $headers, string $body): array
    {
        try {
            return match ([$method, $path]) {
                ['POST', '/api/v1/register'] => [201, $this->register($this->json($body))],
                ['POST', '/api/v1/client-tokens'] => [201, $this->createClientToken($this->json($body))],
                ['GET', '/api/v1/client'] => [200, $this->clientRelease()],
                ['GET', '/api/v1/live/es'] => [200, ['trucks' => (new LiveMap($this->db))->trucks(new I18n('es'))]],
                ['GET', '/api/v1/live/en'] => [200, ['trucks' => (new LiveMap($this->db))->trucks(new I18n('en'))]],
                ['GET', '/api/v1/me'] => [200, $this->me($this->auth($headers))],
                ['POST', '/api/v1/cap-exam'] => [200, $this->payCapExam($this->authGame($headers))],
                ['POST', '/api/v1/profile/dlcs'] => [200, $this->syncDlcs($this->auth($headers), $this->json($body))],
                ['POST', '/api/v1/profile/info'] => [200, $this->syncInfo($this->authGame($headers), $this->inflate($headers, $body))],
                ['POST', '/api/v1/profile/save'] => $this->syncSave($this->authGame($headers), $this->inflate($headers, $body)),
                ['POST', '/api/v1/admin/migrate'] => [200, $this->migrate($headers)],
                ['POST', '/api/v1/telemetry'] => [202, $this->telemetry($this->authGame($headers), $this->json($body))],
                default => throw new HttpError(404, 'Ruta no encontrada'),
            };
        } catch (HttpError $e) {
            return [$e->status, ['error' => $e->getMessage()] + $e->extra];
        }
    }

    private function auth2(): Auth
    {
        return Auth::fromGlobals($this->db, $this->cfg);
    }

    private function register(array $in): array
    {
        try {
            $auth = $this->auth2();
            $auth->throttle('register');
            $auth->record('register', null, true);
            $r = (new Players($this->db))->register(
                (string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), (string) ($in['display_name'] ?? ''),
                (string) ($in['residence_city'] ?? ''), (int) $this->cfg['starting_cash_cents'], (string) ($in['locale'] ?? 'es'),
                !empty($this->cfg['pwned_check'])
            );
            $auth->event($r['user_id'], 'registered');
        } catch (GameError $e) {
            $status = match ($e->getMessage()) { 'err.duplicate' => 409, 'err.too_many' => 429, default => 422 };
            throw new HttpError($status, (new I18n('es'))->t($e->getMessage(), $e->params));
        }
        return ['player_id' => $r['player_id'], 'residence_city' => $r['residence_city']];
    }

    /**
     * El cliente de escritorio se identifica con un token propio, nunca con la contraseña.
     * Mismos límites de intentos que la web y, si la cuenta tiene verificación en dos pasos, pide "otp"
     * (código de la app o de recuperación): sin él responde 401 {"error": ..., "otp_required": true}.
     */
    private function createClientToken(array $in): array
    {
        $auth = $this->auth2();
        try {
            $u = $auth->checkPassword((string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''));
            if (Auth::hasTotp($u)) {
                $otp = (string) ($in['otp'] ?? '');
                if ($otp === '') {
                    throw new HttpError(401, 'Falta el código de verificación en dos pasos', ['otp_required' => true]);
                }
                if (!$auth->verifySecondFactor($u, $otp)) {
                    throw new HttpError(401, 'Código de verificación incorrecto', ['otp_required' => true]);
                }
            }
        } catch (GameError $e) {
            throw $e->getMessage() === 'err.too_many'
                ? new HttpError(429, 'Demasiados intentos. Espera unos minutos.')
                : new HttpError(401, 'Credenciales incorrectas');
        }
        $auth->loginSucceeded($u, 'client_token');
        $token = bin2hex(random_bytes(32));
        $this->db->prepare('INSERT INTO client_tokens (user_id, token_hash, label) VALUES (?, ?, ?)')
            ->execute([$u['id'], hash('sha256', $token), substr((string) ($in['label'] ?? 'PC'), 0, 60)]);
        return ['token' => $token];
    }

    /** Versión publicada del programa de escritorio, para que se actualice solo. */
    private function clientRelease(): array
    {
        $r = (new ClientRelease())->latest() ?? throw new HttpError(404, 'No hay ninguna versión publicada');
        return ['version' => $r['version'], 'file' => $r['file'], 'sha256' => hash_file('sha256', $r['path'])];
    }

    private function auth(array $headers): array
    {
        // Solo la última versión: las antiguas pueden estropear partidas (la 0.1 dejaba el plugin puesto en las normales)
        if ((new ClientRelease())->outdated($headers['x-client-version'] ?? null)) {
            throw new HttpError(426, 'Hay una versión nueva del programa. Descárgala de la web, en Configuración > API - Tracker, y borra esta.', ['code' => 'client_outdated']);
        }
        $h = $headers['authorization'] ?? '';
        if (!preg_match('/^Bearer ([0-9a-f]{64})$/', $h, $m)) {
            throw new HttpError(401, 'Falta el token del cliente');
        }
        $q = $this->db->prepare(
            'SELECT p.*, t.id AS token_id FROM client_tokens t JOIN players p ON p.user_id = t.user_id
             JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.revoked_at IS NULL AND u.deleted_at IS NULL'
        );
        $q->execute([hash('sha256', $m[1])]);
        $player = $q->fetch();
        if (!$player) {
            throw new HttpError(401, 'Token no válido');
        }
        $this->db->prepare('UPDATE client_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$player['token_id']]);
        return $player;
    }

    /**
     * Para lo que viene de una partida de ETS2. Si el jugador ha reiniciado la cuenta, los datos de la partida anterior no
     * valen: el programa manda en X-Career la carrera con la que creó el perfil. Sin la cabecera no se comprueba.
     */
    private function authGame(array $headers): array
    {
        $player = $this->auth($headers);
        $career = $headers['x-career'] ?? null;
        if ($career !== null && $career !== (string) $player['career']) {
            throw new HttpError(409, 'Has reiniciado la cuenta en la web. Cierra ETS2 y pulsa «Jugar» para empezar la partida nueva.', ['code' => 'career_changed']);
        }
        return $player;
    }

    /** Estado que la web impone al guardado. */
    private function serverState(array $player): array
    {
        $cash = $this->ledger->balance($this->ledger->account('player', (int) $player['id'], 'cash'));
        $skills = array_fill_keys(SaveState::SKILLS, 0);
        $q = $this->db->prepare(
            'SELECT lt.game_skill, MAX(lt.skill_value) AS v FROM player_licenses pl
             JOIN license_types lt ON lt.code = pl.license_code
             WHERE pl.player_id = ? AND lt.game_skill IS NOT NULL GROUP BY lt.game_skill'
        );
        $q->execute([$player['id']]);
        foreach ($q->fetchAll() as $r) {
            $skills[$r['game_skill']] = (int) $r['v'];
        }
        $hq = $this->db->prepare('SELECT game_code FROM cities WHERE code = ?');
        $hq->execute([$player['residence_city']]);
        return [
            // el juego solo maneja euros enteros
            'money' => intdiv($cash, 100),
            'skills' => $skills,
            'hq_city' => $hq->fetchColumn(),
        ];
    }

    private function me(array $player): array
    {
        $path = $this->db->prepare('SELECT game_profile_path FROM users WHERE id = ?');
        $path->execute([$player['user_id']]);
        $name = $this->db->prepare('SELECT display_name FROM users WHERE id = ?');
        $name->execute([$player['user_id']]);
        $city = $this->db->prepare('SELECT name FROM cities WHERE code = ?');
        $city->execute([$player['residence_city']]);
        $id = (int) $player['id'];
        $cap = in_array(Licenses::REQUIRED_FOR_JOBS, (new Players($this->db))->licenses($id), true) ? 'owned'
            : ((new Licenses($this->db, $this->ledger))->activeExam($id) ? 'exam' : 'none');
        $fee = $this->db->query("SELECT price_eur FROM license_types WHERE code = '" . Licenses::REQUIRED_FOR_JOBS . "'")->fetchColumn();
        return ['player_id' => $id, 'career' => (int) $player['career'], 'cap' => $cap, 'cap_fee' => (int) $fee,
            'cap_failed' => $cap === 'none' ? (new Licenses($this->db, $this->ledger))->lastFailure($id) : null,
            'display_name' => $name->fetchColumn(), 'current_city' => $player['current_city'],
            'residence_name' => $city->fetchColumn(),
            'game_profile_path' => $path->fetchColumn() ?: null, 'state' => $this->serverState($player)];
    }

    /** Paga la tasa del examen del CAP desde el programa. Repetir la petición no cobra dos veces: con la tasa pagada no hace nada. */
    private function payCapExam(array $player): array
    {
        if ($this->me($player)['cap'] === 'none') {
            try {
                $full = (new Players($this->db))->byUser((int) $player['user_id']);
                (new Licenses($this->db, $this->ledger, $this->cfg['exam_km'] ?? null))->buy($full, Licenses::REQUIRED_FOR_JOBS);
            } catch (GameError $e) {
                throw new HttpError(422, (new I18n('es'))->t($e->getMessage(), $e->params));
            }
        }
        return $this->me($player);
    }

    /** Ficheros dlc_*.scs de la instalación del jugador: deciden sus zonas, vehículos y piezas. */
    private function syncDlcs(array $player, array $in): array
    {
        $files = $in['files'] ?? null;
        if (!is_array($files) || count($files) > 1000) {
            throw new HttpError(422, 'Se espera {"files": ["dlc_....scs"]}');
        }
        $count = (new Dlcs($this->db))->sync((int) $player['id'], array_values($files));
        // Sin el DLC de su ciudad de residencia, el juego no puede tener ahí la sede
        $city = $this->db->prepare('SELECT dlc FROM cities WHERE code = ?');
        $city->execute([$player['residence_city']]);
        return $count + ['residence_ok' => (new Players($this->db))->canUseDlc((int) $player['id'], $city->fetchColumn() ?: null)];
    }

    /**
     * info.sii: si el cliente aún no ha leído los DLC instalados, toma los que usa la partida. Devuelve además la ficha para la partida que
     * escribirá el cliente ("save_info"), con nombre propio y la fecha actual para que salga la primera en la lista.
     */
    private function syncInfo(array $player, string $body): array
    {
        $doc = $this->parseSii($body);
        $container = $doc->first('save_container') ?? throw new HttpError(422, 'No es un info.sii');
        $dlcs = [];
        foreach ((array) ($container['attributes']['dependencies'] ?? []) as $dep) {
            // "dlc|eut2_iberia|DLC - Iberia"
            $parts = explode('|', trim($dep, '"'));
            if (in_array($parts[0], ['dlc', 'rdlc'], true) && isset($parts[1])) {
                $dlcs[] = $parts[1];
            }
        }
        $ins = $this->db->prepare('INSERT IGNORE INTO player_dlcs (player_id, dlc) VALUES (?, ?)');
        foreach ((new Dlcs($this->db))->syncedAt((int) $player['id']) === null ? $dlcs : [] as $d) {
            $ins->execute([$player['id'], $d]);
        }
        $state = $this->serverState($player);
        foreach (['name' => '"ETS2 Economy"', 'file_time' => (string) time(), 'info_money_account' => (string) $state['money']] as $k => $v) {
            if (isset($container['attributes'][$k])) {
                $doc->set($container['id'], $k, $v);
            }
        }
        return ['dlcs' => $dlcs, 'save_info' => $doc->toText()];
    }

    /**
     * game.sii: el servidor lee lo que pasó en el juego, aplica su estado y devuelve el guardado en texto
     * para que el cliente lo escriba antes de cargar la partida.
     */
    private function syncSave(array $player, string $body): array
    {
        $doc = $this->parseSii($body);
        $state = new SaveState($doc);
        try {
            $before = $state->summary();
            $apply = $this->serverState($player);
            $this->checkHeadquarters($player, $doc, $before['hq_city']);
            // La sede no se escribe: el perfil ya se creó en esa ciudad y moverla dejaría el garaje en otra.
            unset($apply['hq_city']);
            $state->applyServerState($apply);
        } catch (\RuntimeException $e) {
            throw new HttpError(422, $e->getMessage());
        }
        $text = $doc->toText();
        $this->db->prepare(
            'INSERT INTO game_profiles (player_id, folder_name, game_version, web_marker, last_save_sha256, last_sync_at)
             VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE last_save_sha256 = VALUES(last_save_sha256), last_sync_at = NOW()'
        )->execute([$player['id'], '', '', bin2hex(random_bytes(16)), hash('sha256', $text)]);
        $this->db->prepare('INSERT INTO telemetry_events (player_id, event_type, game_time_min, payload) VALUES (?, ?, ?, ?)')
            ->execute([$player['id'], 'save_sync', $before['game_time_min'], json_encode($before)]);
        return [200, $text, 'text/plain; charset=utf-8'];
    }

    /**
     * El perfil del juego tiene que tener su sede en la residencia del jugador. También evita aplicar por error la
     * economía de la web a otra partida. Si el guardado no conoce la ciudad (DLC sin instalar) no se comprueba.
     */
    private function checkHeadquarters(array $player, SiiDocument $doc, string $hq): void
    {
        $q = $this->db->prepare('SELECT game_code, has_garage FROM cities WHERE code = ?');
        $q->execute([$player['residence_city']]);
        $home = $q->fetch();
        if ($hq === $home['game_code']) {
            return;
        }
        if (!$home['has_garage']) {
            // ETS2 no deja empezar en una ciudad sin garaje y hace elegir otra: esa pasa a ser la residencia en la web
            $this->db->prepare(
                'UPDATE players p JOIN cities c ON c.game_code = ? AND c.has_garage = 1
                 SET p.current_city = IF(p.current_city = p.residence_city, c.code, p.current_city), p.residence_city = c.code WHERE p.id = ?'
            )->execute([$hq, $player['id']]);
            return;
        }
        if ($doc->byId('garage.' . $home['game_code']) !== null) {
            throw new HttpError(422, "La sede de este perfil es {$hq}, pero tu residencia en la web es {$player['residence_city']}. "
                . 'Borra ese perfil en el juego y vuelve a conectar el programa: creará uno nuevo en esa ciudad.', ['code' => 'hq_mismatch']);
        }
    }

    private const EVENT_TYPES = ['sample', 'job_started', 'job_delivered', 'job_cancelled', 'refuel', 'fine', 'tollgate', 'ferry', 'train', 'tacho_infringement', 'tacho_summary'];

    private function telemetry(array $player, array $in): array
    {
        $events = $in['events'] ?? null;
        if (!is_array($events) || count($events) > 500) {
            throw new HttpError(422, 'Se espera {"events": [...]} con un máximo de 500');
        }
        // Se comprueba el lote entero antes de guardar nada
        foreach ($events as $i => $e) {
            if (!is_array($e) || !in_array($e['type'] ?? null, self::EVENT_TYPES, true)
                || !is_int($e['game_time'] ?? null) || $e['game_time'] < 0 || $e['game_time'] > 0xFFFFFFFF
                || !is_array($e['data'] ?? []) || strlen((string) json_encode($e['data'] ?? [])) > 4000
                || (isset($e['uid']) && !(is_string($e['uid']) && preg_match('/^[\w.:-]{1,60}$/', $e['uid'])))) {
                throw new HttpError(422, "Evento {$i} no válido");
            }
        }
        // "ON DUPLICATE KEY" sin cambios: un reintento con el mismo uid no crea otra fila
        $ins = $this->db->prepare(
            'INSERT INTO telemetry_events (player_id, event_type, game_time_min, payload, client_uid) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE client_uid = VALUES(client_uid)'
        );
        $trips = new Trips($this->db);
        $sample = null;
        // Evento y examen van juntos: si algo falla, el programa reenvía el lote y la entrega sigue contando
        $this->db->beginTransaction();
        try {
            foreach ($events as $e) {
                if ($e['type'] === 'sample') {
                    $sample = $e;
                    continue;
                }
                $data = (array) ($e['data'] ?? []);
                $ins->execute([$player['id'], $e['type'], $e['game_time'], json_encode((object) $data), $e['uid'] ?? null]);
                if ($ins->rowCount() !== 1) {
                    continue; // ya estaba guardado
                }
                $eventId = (int) $this->db->lastInsertId();
                $trip = $trips->record((int) $player['id'], $eventId, $e['type'], $e['game_time'], $data);
                if ($e['type'] === 'job_delivered') {
                    $passed = (new Licenses($this->db, $this->ledger))->examDelivery((int) $player['id'], $data, $this->crashed((int) $player['id'], $eventId));
                    if ($passed !== null) {
                        $trips->markExam($trip, $passed);
                    }
                }
            }
            $this->db->commit();
        } catch (\Throwable $x) {
            $this->db->rollBack();
            throw $x;
        }
        if ($sample !== null) {
            $trips->sample((int) $player['id'], $sample['game_time'], (array) ($sample['data'] ?? []));
            (new LiveMap($this->db))->record((int) $player['id'], $sample['game_time'], (array) ($sample['data'] ?? []));
        }
        return ['accepted' => count($events)];
    }

    /**
     * ¿Hubo una multa por accidente en el trabajo de esta entrega? Cuenta desde que empezó: al reabrir el juego a mitad,
     * el plugin vuelve a apuntar job_started, así que vale el primero que haya tras la entrega o cancelación anterior.
     */
    private function crashed(int $playerId, int $deliveryId): bool
    {
        $id = function (string $sql, array $args): int {
            $q = $this->db->prepare($sql);
            $q->execute($args);
            return (int) $q->fetchColumn();
        };
        $previous = $id("SELECT MAX(id) FROM telemetry_events WHERE player_id = ? AND id < ? AND event_type IN ('job_delivered', 'job_cancelled')", [$playerId, $deliveryId]);
        $start = $id("SELECT MIN(id) FROM telemetry_events WHERE player_id = ? AND id > ? AND event_type = 'job_started'", [$playerId, $previous]);
        return $id("SELECT COUNT(*) FROM telemetry_events WHERE player_id = ? AND id > ? AND id < ? AND event_type = 'fine'
            AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.\"fine.offence\"')) = 'crash'", [$playerId, max($previous, $start), $deliveryId]) > 0;
    }

    /** Lo llama el despliegue tras subir los ficheros. Desactivado si no hay migrate_token. */
    private function migrate(array $headers): array
    {
        $expected = (string) ($this->cfg['migrate_token'] ?? '');
        $given = (string) ($headers['x-migrate-token'] ?? '');
        if (strlen($expected) < 32 || !hash_equals($expected, $given)) {
            throw new HttpError(403, 'No autorizado');
        }
        $applied = (new \Ets2Economy\Migrator($this->db, __DIR__ . '/../../migrations'))->migrate();
        return ['applied' => $applied];
    }

    /** El cliente comprime los guardados (en texto pasan de 10 MB) para no chocar con el límite de subida del hosting. */
    private function inflate(array $headers, string $body): string
    {
        if (strtolower($headers['content-encoding'] ?? '') !== 'gzip') {
            return $body;
        }
        $data = @gzdecode($body, (int) $this->cfg['max_save_bytes'] + 1);
        if ($data === false) {
            throw new HttpError(422, 'Fichero comprimido no válido o demasiado grande');
        }
        return $data;
    }

    private function parseSii(string $body): SiiDocument
    {
        if ($body === '' || strlen($body) > (int) $this->cfg['max_save_bytes']) {
            throw new HttpError(413, 'Fichero vacío o demasiado grande');
        }
        try {
            return SiiDocument::fromAny($body);
        } catch (\Ets2Economy\Sii\SiiException $e) {
            throw new HttpError(422, 'Guardado no válido: ' . $e->getMessage());
        }
    }

    private function json(string $body): array
    {
        $d = json_decode($body, true);
        if (!is_array($d)) {
            throw new HttpError(400, 'JSON no válido');
        }
        return $d;
    }
}
