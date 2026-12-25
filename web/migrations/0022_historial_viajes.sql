-- Historial de viajes: una fila por cada trabajo hecho en ETS2. Su registro son los eventos de telemetry_events con su trip_id.
CREATE TABLE trips (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id         BIGINT UNSIGNED NOT NULL,
    status            ENUM('in_progress','delivered','cancelled','abandoned') NOT NULL DEFAULT 'in_progress',
    exam              ENUM('passed','failed') NULL,          -- la entrega fue el examen del CAP
    cargo_id          VARCHAR(60) NOT NULL DEFAULT '',       -- códigos del juego
    from_city         VARCHAR(60) NOT NULL DEFAULT '',
    from_company      VARCHAR(60) NOT NULL DEFAULT '',
    to_city           VARCHAR(60) NOT NULL DEFAULT '',
    to_company        VARCHAR(60) NOT NULL DEFAULT '',
    cargo_name        VARCHAR(80) NOT NULL DEFAULT '',       -- nombres en el idioma del juego
    from_company_name VARCHAR(80) NOT NULL DEFAULT '',
    to_company_name   VARCHAR(80) NOT NULL DEFAULT '',
    mass_kg           INT UNSIGNED NULL,
    planned_km        INT UNSIGNED NULL,
    distance_km       DECIMAL(8,1) NOT NULL DEFAULT 0,
    truck             VARCHAR(80) NOT NULL DEFAULT '',
    started_game_min  INT UNSIGNED NOT NULL,
    due_game_min      INT UNSIGNED NULL,
    finished_game_min INT UNSIGNED NULL,
    started_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at       DATETIME NULL,
    cargo_damage      DECIMAL(6,5) NOT NULL DEFAULT 0,
    max_speed_kmh     DECIMAL(5,1) NOT NULL DEFAULT 0,
    fuel_used_l       DECIMAL(8,1) NOT NULL DEFAULT 0,
    drive_min         INT UNSIGNED NULL,                     -- con las muestras; lo sustituye el tacógrafo si envía su resumen
    work_min          INT UNSIGNED NULL,                     -- solo del tacógrafo
    rest_min          INT UNSIGNED NULL,
    game_revenue      INT NULL,                              -- euros de ETS2, no de la web; negativo si es la penalización por cancelar
    xp                INT NULL,
    job_id            BIGINT UNSIGNED NULL,                  -- trabajo de la bolsa que se liquidó con esta entrega
    paid_cents        BIGINT NULL,
    last_sample       JSON NULL,
    first_event       BIGINT UNSIGNED NULL,
    last_event        BIGINT UNSIGNED NULL,
    FOREIGN KEY (player_id) REFERENCES players(id),
    FOREIGN KEY (job_id) REFERENCES jobs(id),
    KEY ix_player_status (player_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recorrido en coordenadas de ETS2.
CREATE TABLE trip_points (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trip_id       BIGINT UNSIGNED NOT NULL,
    game_time_min INT UNSIGNED NOT NULL,
    x             FLOAT NOT NULL,
    z             FLOAT NOT NULL,
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE telemetry_events ADD COLUMN trip_id BIGINT UNSIGNED NULL,
    ADD FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE SET NULL;

-- Viajes ya terminados: cada entrega o cancelación, con el primer job_started de la misma carga y destino desde la anterior.
INSERT INTO trips (player_id, status, cargo_id, from_city, to_city, distance_km, cargo_damage, started_game_min, finished_game_min, started_at, finished_at, game_revenue, xp, first_event, last_event)
SELECT e.player_id, IF(e.event_type = 'job_delivered', 'delivered', 'cancelled'), s.cargo, s.source, s.dest,
       LEAST(10000, COALESCE(JSON_EXTRACT(e.payload, '$."distance.km"') + 0, 0)),
       LEAST(1, COALESCE(JSON_EXTRACT(e.payload, '$."cargo.damage"') + 0, 0)),
       s.game_time_min, e.game_time_min, s.received_at, e.received_at,
       COALESCE(JSON_EXTRACT(e.payload, '$.revenue') + 0, -(JSON_EXTRACT(e.payload, '$."cancel.penalty"') + 0)),
       JSON_EXTRACT(e.payload, '$."earned.xp"') + 0, s.id, e.id
FROM (SELECT t.*, LAG(t.id, 1, 0) OVER (PARTITION BY t.player_id ORDER BY t.id) AS previous
      FROM telemetry_events t WHERE t.event_type IN ('job_delivered', 'job_cancelled')) e
JOIN (SELECT id, player_id, game_time_min, received_at,
             COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload, '$."cargo.id"')), '') AS cargo,
             COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload, '$."source.city.id"')), '') AS source,
             COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload, '$."destination.city.id"')), '') AS dest
      FROM telemetry_events WHERE event_type = 'job_started') s
  ON s.id = (SELECT MIN(f.id) FROM telemetry_events f
             WHERE f.player_id = e.player_id AND f.event_type = 'job_started' AND f.id > e.previous AND f.id < e.id
               AND JSON_EXTRACT(f.payload, '$."cargo.id"') = JSON_EXTRACT(e.payload, '$."cargo.id"')
               AND JSON_EXTRACT(f.payload, '$."destination.city.id"') = JSON_EXTRACT(e.payload, '$."destination.city.id"'))
ORDER BY e.id;

UPDATE trips t JOIN telemetry_events s ON s.id = t.first_event
SET t.cargo_name        = LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.payload, '$.cargo')), ''), 80),
    t.from_company      = LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.payload, '$."source.company.id"')), ''), 60),
    t.to_company        = LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.payload, '$."destination.company.id"')), ''), 60),
    t.from_company_name = LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.payload, '$."source.company"')), ''), 80),
    t.to_company_name   = LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.payload, '$."destination.company"')), ''), 80),
    t.mass_kg           = JSON_EXTRACT(s.payload, '$."cargo.mass"') + 0,
    t.planned_km        = JSON_EXTRACT(s.payload, '$."planned_distance.km"') + 0,
    t.due_game_min      = NULLIF(LEAST(JSON_EXTRACT(s.payload, '$."delivery.time"') + 0, 4294967295), 4294967295);

UPDATE telemetry_events e JOIN trips t ON t.player_id = e.player_id AND e.id BETWEEN t.first_event AND t.last_event
SET e.trip_id = t.id WHERE e.event_type <> 'save_sync';

-- El examen se cierra en la misma petición que guarda la entrega
UPDATE trips t JOIN license_exams x ON x.player_id = t.player_id AND x.status <> 'in_progress'
    AND x.finished_at BETWEEN t.finished_at AND t.finished_at + INTERVAL 5 SECOND
SET t.exam = x.status WHERE t.status = 'delivered' AND x.crashed IS NOT NULL;

ALTER TABLE trips DROP COLUMN first_event, DROP COLUMN last_event;
