<?php
declare(strict_types=1);

namespace Ets2Economy\Http;

use Ets2Economy\Domain\ClientRelease;
use Ets2Economy\Domain\Damages;
use Ets2Economy\Domain\Dlcs;
use Ets2Economy\Domain\Economy;
use Ets2Economy\Domain\Fines;
use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\GameVehicle;
use Ets2Economy\Domain\Garages;
use Ets2Economy\Domain\Insurance;
use Ets2Economy\Domain\IntroJob;
use Ets2Economy\Domain\JobBoard;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\LiveMap;
use Ets2Economy\Domain\Loans;
use Ets2Economy\Domain\Players;
use Ets2Economy\Domain\Rentals;
use Ets2Economy\Domain\Travel;
use Ets2Economy\Domain\Trips;
use Ets2Economy\Domain\VehicleState;
use Ets2Economy\Game\JobOffers;
use Ets2Economy\Game\OwnedGarages;
use Ets2Economy\Game\OwnedVehicles;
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
            'SELECT p.*, t.id AS token_id, COALESCE(t.last_used_at < NOW() - INTERVAL 1 MINUTE, 1) AS token_idle FROM client_tokens t JOIN players p ON p.user_id = t.user_id
             JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.revoked_at IS NULL AND u.deleted_at IS NULL'
        );
        $q->execute([hash('sha256', $m[1])]);
        $player = $q->fetch();
        if (!$player) {
            throw new HttpError(401, 'Token no válido');
        }
        // El programa llama cada 5 s: con saber el minuto basta
        if ($player['token_idle']) {
            $this->db->prepare('UPDATE client_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$player['token_id']]);
        }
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

    private function activeJob(array $player): ?array
    {
        return (new JobBoard($this->db, $this->ledger))->active((int) $player['id']);
    }

    /** Estado que la web impone al guardado. $job es el trabajo aceptado (ver activeJob). */
    private function serverState(array $player, ?array $job): array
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
        if ($job !== null) {
            // Quién puede llevar qué ya lo ha decidido la web al aceptar: que ETS2 no lo bloquee por distancia, valor, fragilidad o plazo
            foreach (['long_dist', 'heavy', 'fragile', 'urgent'] as $s) {
                $skills[$s] = 6;
            }
            if (str_starts_with($job['required_license'], 'ADR')) {
                $skills['adr'] = 63;
            }
        }
        $hq = $this->db->prepare('SELECT game_code FROM cities WHERE code = ?');
        $hq->execute([$player['residence_city']]);
        return [
            // el juego solo maneja euros enteros; las deudas se quedan en la web, porque ETS2 embarga con el saldo en negativo
            'money' => max(0, intdiv($cash, 100)),
            'skills' => $skills,
            'hq_city' => $hq->fetchColumn(),
        ];
    }

    /**
     * Huella de lo que la web impone a la partida. El programa la compara con la de la última partida que preparó: si cambia
     * (cobro, compra, trabajo aceptado…), el juego se ha quedado atrás y hay que volver a cargarla.
     */
    private function syncKey(array $player, ?array $job, array $state): string
    {
        $vehicles = new GameVehicle($this->db);
        return substr(hash('sha256', (string) json_encode([$player['career'], $state, $job['id'] ?? null, $this->introPending((int) $player['id']),
            $vehicles->fingerprint((int) $player['id'], 'truck'), $vehicles->fingerprint((int) $player['id'], 'trailer'), $this->garages()->forGame((int) $player['id']),
            ...(($player['empty_trip_to'] ?? null) === null ? [] : [$player['empty_trip_to']])])), 0, 16);
    }

    /** ¿Le falta la entrega con la que ETS2 obliga a empezar? Es un trabajo de introducción: no viene de la bolsa. */
    private function introPending(int $id): bool
    {
        $q = $this->db->prepare('SELECT driven_km FROM players WHERE id = ?');
        $q->execute([$id]);
        return (int) $q->fetchColumn() === 0;
    }

    /** ¿Ha entregado algo en esta carrera? Hasta entonces, ETS2 le obliga a hacer la entrega de introducción aunque la deje a medias. */
    private function delivered(int $id): bool
    {
        $q = $this->db->prepare("SELECT 1 FROM trips WHERE player_id = ? AND status = 'delivered' LIMIT 1");
        $q->execute([$id]);
        return $q->fetchColumn() !== false;
    }

    private function me(array $player): array
    {
        (new IntroJob($this->db, $this->ledger))->settle((int) $player['id']); // las hechas antes de que se pagara
        $q = $this->db->prepare('SELECT u.display_name, c.name AS residence FROM users u LEFT JOIN cities c ON c.code = ? WHERE u.id = ?');
        $q->execute([$player['residence_city'], $player['user_id']]);
        $user = $q->fetch();
        $id = (int) $player['id'];
        $job = $this->activeJob($player);
        $state = $this->serverState($player, $job);
        // "cap" solo es para los programas anteriores a la 0.14.0, que sin él piden pagar el examen
        return ['player_id' => $id, 'career' => (int) $player['career'], 'cap' => 'owned',
            'job' => $job === null ? null : ['cargo' => $job['cargo_name'], 'cargo_en' => $job['cargo_name_en'], 'from' => $job['from_name'], 'from_en' => $job['from_name_en'],
                'to' => $job['to_name'], 'to_en' => $job['to_name_en'], 'reward' => intdiv(Economy::pay((int) $job['reward_cents'], JobBoard::ownTruck($player)), 100), 'started' => $job['status'] === 'in_progress',
                // Los del juego: el programa cierra ETS2 si se conduce con otro trabajo
                'cargo_id' => $job['cargo'], 'from_id' => $job['from_game'], 'to_id' => $job['to_game']],
            'intro' => !$this->delivered($id),
            // Viaje en vacío: el programa deja conducir sin trabajo hasta esa ciudad
            'empty_trip' => $this->emptyTrip($player),
            // Con camión propio el trabajo se coge en «Mercado de transportes»: «Trabajo rápido» siempre presta uno
            'own_truck' => (new GameVehicle($this->db))->forGame($id, 'truck') !== null,
            'sync' => $this->syncKey($player, $job, $state), 'display_name' => $user['display_name'], 'current_city' => $player['current_city'],
            'residence_name' => $user['residence'] ?? false,
            'state' => $state];
    }

    /** @return array{to:string, to_en:string}|null ciudad a la que va con su camión, sin carga */
    private function emptyTrip(array $player): ?array
    {
        if ($player['empty_trip_to'] === null) {
            return null;
        }
        $q = $this->db->prepare('SELECT name AS `to`, name_en AS to_en FROM cities WHERE code = ?');
        $q->execute([$player['empty_trip_to']]);
        return $q->fetch() ?: null;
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
        $state = $this->serverState($player, $this->activeJob($player));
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
            $apply = $this->serverState($player, $this->activeJob($player));
            $this->checkHeadquarters($player, $doc, $before['hq_city']);
            // La sede no se escribe: el perfil ya se creó en esa ciudad y moverla dejaría el garaje en otra.
            unset($apply['hq_city']);
            $state->applyServerState($apply);
            $this->putVehicles($player, $doc);
            $state->lockScreens();
            $this->putJob($player, $doc, $before['current_job']);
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
     * Pone en la partida el camión y el remolque que conduce en la web y quita los comprados dentro del juego. Antes de la primera entrega no se
     * toca nada: ETS2 obliga a hacerla con un camión prestado.
     */
    private function putVehicles(array $player, SiiDocument $doc): void
    {
        if ($this->introPending((int) $player['id'])) {
            return;
        }
        $vehicles = new GameVehicle($this->db);
        $truck = $vehicles->forGame((int) $player['id'], 'truck');
        $trailer = $vehicles->forGame((int) $player['id'], 'trailer');
        if ((new OwnedVehicles($doc))->apply($truck, $trailer)) {
            foreach (array_filter([$truck, $trailer]) as $v) {
                (new VehicleState($this->db))->written($v['id']);
            }
        }
        (new OwnedGarages($doc))->apply($this->garages()->forGame((int) $player['id']));
    }

    private function garages(): Garages
    {
        return new Garages($this->db, $this->ledger);
    }

    /**
     * Deja en «Trabajo rápido» solo el trabajo aceptado en la web, o nada si no hay ninguno: lo demás no se cobraría. Antes de la
     * primera entrega quedan las del juego, porque ETS2 obliga a coger una para empezar.
     */
    private function putJob(array $player, SiiDocument $doc, string $current): void
    {
        $offers = new JobOffers($doc);
        $board = new JobBoard($this->db, $this->ledger);
        $job = $board->active((int) $player['id']);
        if (!$offers->known() || ($job === null && $this->introPending((int) $player['id']))) {
            return;
        }
        $offers->clear();
        if ($job === null || $current !== 'null') {
            return;
        }
        $used = $offers->put(['id' => (int) $job['id'], 'cargo' => $job['cargo'], 'from_city' => $job['from_game'], 'from_company' => $job['from_company'],
            'to_city' => $job['to_game'], 'to_company' => $job['to_company'], 'distance_km' => (int) $job['distance_km']]);
        if ($used === null) {
            throw new HttpError(422, "No se puede llevar a ETS2 el trabajo de {$job['from_name']} a {$job['to_name']}: tu partida no tiene empresas en esas ciudades. "
                . 'Renuncia a él en la Bolsa de trabajo.', ['code' => 'job_not_possible']);
        }
        $board->setCompanies((int) $job['id'], $used['from'], $used['to']);
        // Está guardado sin trabajo en curso: si constaba como empezado, se dejó a medias y hay que volver a cogerlo
        $board->setStarted((int) $job['id'], false);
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
            (new VehicleState($this->db))->follow((int) $player['id']);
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
        $board = new JobBoard($this->db, $this->ledger);
        $insurance = new Insurance($this->db, $this->ledger);
        // Evento y pago van juntos: si algo falla, el programa reenvía el lote y la entrega sigue contando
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
                $job = in_array($e['type'], ['job_started', 'job_delivered', 'job_cancelled'], true) ? $board->matching((int) $player['id'], $data) : null;
                $payCents = 0;
                if ($job !== null && $e['type'] === 'job_delivered') {
                    $paid = $board->deliver((new Players($this->db))->byUser((int) $player['user_id']), max(0, (int) ($data['delivery.time'] ?? 0)),
                        $trips->cargoDamage($trip), $trips->running($trip), $trips->ownTruck($trip));
                    $trips->markPaid($trip, (int) $job['id'], $paid);
                    $payCents = $paid['pay_cents'];
                } elseif ($job !== null) {
                    $board->setStarted((int) $job['id'], $e['type'] === 'job_started');
                }
                if ($e['type'] === 'job_delivered' || $e['type'] === 'job_cancelled') {
                    $q = $this->db->prepare('SELECT game_time_min FROM players WHERE id = ?');
                    $q->execute([$player['id']]);
                    $clock = (int) $q->fetchColumn();
                    (new Fines($this->db, $this->ledger))->settle((int) $player['id'], $trip, $clock);
                    (new Damages($this->db, $this->ledger))->settle((int) $player['id'], $trip, $payCents, $clock);
                    $truck = $trips->truckId($trip);
                    $insurance->closeTrip((int) $player['id'], $trip, $truck);
                    if ($job !== null && $e['type'] === 'job_delivered') {
                        $insurance->cargoDamage((int) $player['id'], $trip, $truck, $trips->cargoDamage($trip), $job);
                    }
                } elseif ($e['type'] === 'tacho_infringement' || ($e['type'] === 'fine' && ($data['fine.offence'] ?? null) !== 'crash')) {
                    $insurance->offence((int) $player['id']);
                }
                if ($e['type'] === 'job_delivered') {
                    // La experiencia cuenta conduzca lo que conduzca: también la entrega con la que empieza ETS2
                    $this->db->prepare('UPDATE players SET driven_km = driven_km + ? WHERE id = ?')
                        ->execute([(int) round(max(0, min(20000, (float) ($data['distance.km'] ?? 0)))), $player['id']]);
                    if ($job === null) {
                        (new IntroJob($this->db, $this->ledger))->settle((int) $player['id']);
                    }
                    if ($job === null && $board->active((int) $player['id']) === null) {
                        // Fuera de la bolsa también se llega al destino. Si la web no conoce la ciudad, se queda donde estaba
                        $this->db->prepare('UPDATE players p JOIN cities c ON c.game_code = ? SET p.current_city = c.code WHERE p.id = ?')
                            ->execute([is_string($data['destination.city.id'] ?? null) ? $data['destination.city.id'] : '', $player['id']]);
                        (new VehicleState($this->db))->follow((int) $player['id']);
                    }
                }
            }
            $this->db->commit();
        } catch (\Throwable $x) {
            $this->db->rollBack();
            throw $x;
        }
        // La entrega adelanta el reloj: se cobran las cuotas del banco que hayan vencido
        (new Loans($this->db, $this->ledger))->collect((int) $player['id']);
        if ($sample !== null) {
            // Juntas: se escribe una vez en disco y no cuatro
            $this->db->beginTransaction();
            try {
                foreach ([$trips->sample(...), (new VehicleState($this->db))->sample(...), (new LiveMap($this->db))->record(...)] as $save) {
                    $save((int) $player['id'], $sample['game_time'], (array) ($sample['data'] ?? []));
                }
                $this->db->commit();
            } catch (\Throwable $x) {
                $this->db->rollBack();
                throw $x;
            }
        }
        if ($sample !== null && (new Travel($this->db, $this->ledger))->reach($player, (array) ($sample['data'] ?? []))) {
            $player = (new Players($this->db))->byUser((int) $player['user_id']); // el viaje en vacío ha terminado
        }
        (new Rentals($this->db, $this->ledger))->settle((int) $player['id']);
        $job = $this->activeJob($player);
        return ['accepted' => count($events), 'sync' => $this->syncKey($player, $job, $this->serverState($player, $job))];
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
