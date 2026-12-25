-- Taller y desgaste: estado de cada vehículo, quién lo conduce y su historial.

-- Las muestras llegan cada 5 s y gastan millonésimas: con 5 decimales se perderían al redondear.
ALTER TABLE vehicles
    MODIFY wear_engine       DECIMAL(9,8) NOT NULL DEFAULT 0, MODIFY wear_engine_unfixable       DECIMAL(9,8) NOT NULL DEFAULT 0,
    MODIFY wear_transmission DECIMAL(9,8) NOT NULL DEFAULT 0, MODIFY wear_transmission_unfixable DECIMAL(9,8) NOT NULL DEFAULT 0,
    MODIFY wear_cabin        DECIMAL(9,8) NOT NULL DEFAULT 0, MODIFY wear_cabin_unfixable        DECIMAL(9,8) NOT NULL DEFAULT 0,
    MODIFY wear_chassis      DECIMAL(9,8) NOT NULL DEFAULT 0, MODIFY wear_chassis_unfixable      DECIMAL(9,8) NOT NULL DEFAULT 0,
    MODIFY wear_wheels       DECIMAL(9,8) NOT NULL DEFAULT 0,
    ADD COLUMN wear_body           DECIMAL(9,8) NOT NULL DEFAULT 0 AFTER wear_cabin_unfixable,   -- caja de carga del remolque
    ADD COLUMN wear_body_unfixable DECIMAL(9,8) NOT NULL DEFAULT 0 AFTER wear_body,
    ADD COLUMN last_service_km     INT UNSIGNED NOT NULL DEFAULT 0 AFTER odometer_km,
    ADD COLUMN renter_player_id    BIGINT UNSIGNED NULL AFTER owner_id,                          -- quien lo usa si está alquilado; NULL = su dueño
    ADD COLUMN game_sample         JSON NULL,                                                    -- última muestra de ETS2, para sumar solo lo nuevo
    ADD CONSTRAINT fk_vehicle_renter FOREIGN KEY (renter_player_id) REFERENCES players(id);

-- La matrícula es lo que une el vehículo de la web con el de ETS2: no puede repetirse.
UPDATE vehicles v JOIN vehicles w ON w.plate = v.plate AND w.id < v.id SET v.plate = CONCAT(LPAD(v.id MOD 10000, 4, '0'), ' ZZZ');
ALTER TABLE vehicles ADD UNIQUE KEY uq_vehicle_plate (plate);

-- El camión y el remolque con los que el jugador conduce en ETS2. NULL = los pone la empresa del trabajo.
ALTER TABLE players
    ADD COLUMN active_truck_id   BIGINT UNSIGNED NULL,
    ADD COLUMN active_trailer_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_player_truck   FOREIGN KEY (active_truck_id)   REFERENCES vehicles(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_player_trailer FOREIGN KEY (active_trailer_id) REFERENCES vehicles(id) ON DELETE SET NULL;

-- Con qué vehículos de la web se hizo el viaje (NULL = del sistema) y lo descontado del pago por los golpes.
ALTER TABLE trips
    ADD COLUMN truck_vehicle_id    BIGINT UNSIGNED NULL AFTER truck,
    ADD COLUMN trailer_vehicle_id  BIGINT UNSIGNED NULL AFTER truck_vehicle_id,
    ADD COLUMN damage_charge_cents BIGINT NULL AFTER paid_cents,
    ADD CONSTRAINT fk_trip_truck   FOREIGN KEY (truck_vehicle_id)   REFERENCES vehicles(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_trip_trailer FOREIGN KEY (trailer_vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL;

-- Historial del vehículo. Le sigue al cambiar de dueño.
CREATE TABLE vehicle_log (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id       BIGINT UNSIGNED NOT NULL,
    driver_player_id BIGINT UNSIGNED NULL,
    trip_id          BIGINT UNSIGNED NULL,
    kind             ENUM('damage','fine','repair','renew','service','charge','upgrade') NOT NULL,
    odometer_km      INT UNSIGNED NOT NULL,
    game_time_min    INT UNSIGNED NULL,
    cost_cents       BIGINT NULL,
    data             JSON NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
    FOREIGN KEY (driver_player_id) REFERENCES players(id),
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE SET NULL,
    KEY ix_log_vehicle (vehicle_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vehículos que ya existen: los remolques no tienen motor, caja ni cabina, y parte del desgaste de los usados es permanente.
UPDATE vehicles SET wear_body = wear_cabin, wear_cabin = 0, wear_engine = 0, wear_transmission = 0 WHERE kind = 'trailer';
UPDATE vehicles SET wear_engine_unfixable = wear_engine * 0.25, wear_transmission_unfixable = wear_transmission * 0.25,
    wear_cabin_unfixable = wear_cabin * 0.25, wear_body_unfixable = wear_body * 0.25, wear_chassis_unfixable = wear_chassis * 0.25;
UPDATE vehicles SET last_service_km = odometer_km - odometer_km MOD 30000;

-- Quien ya tenga vehículos conduce con el último que consiguió.
UPDATE players p SET
    active_truck_id = (SELECT MAX(v.id) FROM vehicles v WHERE v.kind = 'truck' AND v.owner_type = 'player' AND v.owner_id = p.id
                       AND NOT EXISTS (SELECT 1 FROM vehicle_listings l WHERE l.vehicle_id = v.id AND l.status = 'active')),
    active_trailer_id = (SELECT MAX(v.id) FROM vehicles v WHERE v.kind = 'trailer' AND v.owner_type = 'player' AND v.owner_id = p.id
                         AND NOT EXISTS (SELECT 1 FROM vehicle_listings l WHERE l.vehicle_id = v.id AND l.status = 'active'));
