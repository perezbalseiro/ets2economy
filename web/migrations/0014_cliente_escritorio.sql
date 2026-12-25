-- Cliente de escritorio: estado en directo y eventos sin duplicados.

-- Última muestra de cada jugador (posición, velocidad, carga). Una fila por jugador: las muestras llegan cada pocos
-- segundos y guardarlas todas en telemetry_events llenaría la base de datos.
CREATE TABLE player_live (
    player_id     BIGINT UNSIGNED PRIMARY KEY,
    game_time_min INT UNSIGNED NOT NULL,
    payload       JSON NOT NULL,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Identificador que pone el cliente a cada evento (fichero y posición): si reintenta un envío, no se guarda dos veces.
ALTER TABLE telemetry_events ADD COLUMN client_uid VARCHAR(60) NULL,
    ADD UNIQUE KEY uq_player_uid (player_id, client_uid);
