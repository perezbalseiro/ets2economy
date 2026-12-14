<?php
declare(strict_types=1);

namespace Ets2Economy\Http;

use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\Players;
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
                ['GET', '/api/v1/me'] => [200, $this->me($this->auth($headers))],
                ['POST', '/api/v1/profile/info'] => [200, $this->syncInfo($this->auth($headers), $body)],
                ['POST', '/api/v1/profile/save'] => $this->syncSave($this->auth($headers), $body),
                ['POST', '/api/v1/admin/migrate'] => [200, $this->migrate($headers)],
                ['POST', '/api/v1/telemetry'] => [202, $this->telemetry($this->auth($headers), $this->json($body))],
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

    private function auth(array $headers): array
    {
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
        return [
            // el juego solo maneja euros enteros
            'money' => intdiv($cash, 100),
            'skills' => $skills,
            'hq_city' => $player['residence_city'],
        ];
    }

    private function me(array $player): array
    {
        $path = $this->db->prepare('SELECT game_profile_path FROM users WHERE id = ?');
        $path->execute([$player['user_id']]);
        return ['player_id' => (int) $player['id'], 'current_city' => $player['current_city'],
            'game_profile_path' => $path->fetchColumn() ?: null, 'state' => $this->serverState($player)];
    }

    /** info.sii: registra los DLC del jugador para limitar zonas. */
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
        foreach ($dlcs as $d) {
            $ins->execute([$player['id'], $d]);
        }
        return ['dlcs' => $dlcs];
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
            $state->applyServerState($this->serverState($player));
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

    private const EVENT_TYPES = ['sample', 'job_started', 'job_delivered', 'job_cancelled', 'refuel', 'fine', 'tollgate', 'ferry', 'train'];

    private function telemetry(array $player, array $in): array
    {
        $events = $in['events'] ?? null;
        if (!is_array($events) || count($events) > 500) {
            throw new HttpError(422, 'Se espera {"events": [...]} con un máximo de 500');
        }
        $ins = $this->db->prepare('INSERT INTO telemetry_events (player_id, event_type, game_time_min, payload) VALUES (?, ?, ?, ?)');
        $n = 0;
        foreach ($events as $e) {
            if (!is_array($e) || !in_array($e['type'] ?? null, self::EVENT_TYPES, true) || !is_int($e['game_time'] ?? null)) {
                throw new HttpError(422, "Evento {$n} no válido");
            }
            $ins->execute([$player['id'], $e['type'], $e['game_time'], json_encode($e['data'] ?? new \stdClass())]);
            $n++;
        }
        return ['accepted' => $n];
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
