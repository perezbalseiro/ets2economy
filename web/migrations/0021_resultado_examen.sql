-- Motivo del suspenso en el examen del CAP, para explicarlo en la web y en el programa: multa por choque o daños de la carga.
-- Quedan vacíos en los exámenes simulados.
ALTER TABLE license_exams ADD COLUMN crashed TINYINT(1) NULL, ADD COLUMN cargo_damage DECIMAL(5,4) NULL;

-- Exámenes ya hechos: los daños están en la entrega. Con menos del 10 %, el suspenso solo pudo ser por un choque.
UPDATE license_exams e
JOIN telemetry_events t ON t.id = (
    SELECT MAX(d.id) FROM (SELECT id, player_id, received_at FROM telemetry_events WHERE event_type = 'job_delivered') d
    WHERE d.player_id = e.player_id AND d.received_at BETWEEN e.created_at AND e.finished_at
)
SET e.cargo_damage = LEAST(1, JSON_EXTRACT(t.payload, '$."cargo.damage"') + 0)
WHERE e.status <> 'in_progress' AND JSON_EXTRACT(t.payload, '$."cargo.damage"') IS NOT NULL;
UPDATE license_exams SET crashed = (status = 'failed' AND cargo_damage < 0.10) WHERE cargo_damage IS NOT NULL;
