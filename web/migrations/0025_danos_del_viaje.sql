-- Daños del camión y del remolque en el viaje, aparte de los de la carga. NULL es que no se sabe, que no es lo mismo que 0.
ALTER TABLE trips MODIFY cargo_damage DECIMAL(6,5) NULL,
    ADD COLUMN truck_damage DECIMAL(6,5) NULL AFTER cargo_damage,
    ADD COLUMN trailer_damage DECIMAL(6,5) NULL AFTER truck_damage;

-- El plugin puede avisar del trabajo antes de que el juego ponga en marcha su reloj, y el viaje quedaba empezado en el minuto 0.
-- La entrega dice cuánto ha durado el trabajo.
UPDATE trips t JOIN telemetry_events e ON e.trip_id = t.id AND e.event_type = 'job_delivered'
SET t.started_game_min = t.finished_game_min - (JSON_EXTRACT(e.payload, '$."delivery.time"') + 0)
WHERE t.started_game_min = 0 AND JSON_EXTRACT(e.payload, '$."delivery.time"') + 0 BETWEEN 1 AND t.finished_game_min;

-- La 0022 apuntaba un 0 si la entrega no traía los daños de la carga.
UPDATE trips t JOIN telemetry_events e ON e.trip_id = t.id AND e.event_type IN ('job_delivered', 'job_cancelled')
SET t.cargo_damage = NULL WHERE t.cargo_damage = 0 AND t.last_sample IS NULL AND JSON_EXTRACT(e.payload, '$."cargo.damage"') IS NULL;

-- Primer viaje de Jorge (Murcia, papel de oficina), hecho antes de que existiera el historial. ETS2 lo dio por intacto, pero sus
-- muestras llegaron al 0,7 % en la carga, y los guardados automáticos de la partida tienen el desgaste del camión (13 minutos
-- antes de entregar) y del remolque (al entregar). El camión tenía 19 km, así que se cuenta todo como del viaje. La hora es la
-- de cada lectura, no la del golpe.
UPDATE trips SET cargo_damage = 0.00693, truck_damage = 0.0481, trailer_damage = 0.0468
WHERE id = 1 AND status = 'delivered' AND cargo_id = 'paper' AND from_company = 'trans_cab' AND to_company = 'ika_bohag' AND finished_game_min = 665 AND last_sample IS NULL;
INSERT INTO telemetry_events (player_id, trip_id, event_type, game_time_min, payload)
SELECT player_id, id, 'truck_damage', 652, '{"parts":{"engine":0.011,"transmission":0.0066,"cabin":0.0385,"chassis":0.0481,"wheels":0.0072}}' FROM trips WHERE id = 1 AND truck_damage = 0.0481
UNION ALL SELECT player_id, id, 'cargo_damage', 662, '{"from":0,"to":0.00693}' FROM trips WHERE id = 1 AND truck_damage = 0.0481
UNION ALL SELECT player_id, id, 'trailer_damage', 665, '{"parts":{"body":0.0374,"chassis":0.0468,"wheels":0.0071}}' FROM trips WHERE id = 1 AND truck_damage = 0.0481;
