-- Fase 1: plataforma web (zona pública SEO + panel del jugador).
-- Mapa provisional con coordenadas reales (lat/lon) para calcular distancias. Se sustituirá por la importación
-- desde los ficheros del juego; los códigos de ciudad y DLC son los del juego cuando se conocen.

CREATE TABLE dlcs (
    code  VARCHAR(40) PRIMARY KEY,
    name  VARCHAR(80) NOT NULL,
    slug  VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO dlcs (code, name, slug) VALUES
 ('eut2_east', 'Going East!', 'going-east'),
 ('eut2_north', 'Scandinavia', 'scandinavia'),
 ('eut2_fr', 'Vive la France!', 'vive-la-france'),
 ('eut2_it', 'Italia', 'italia'),
 ('eut2_balt', 'Beyond the Baltic Sea', 'beyond-the-baltic-sea'),
 ('eut2_blkss', 'Road to the Black Sea', 'road-to-the-black-sea'),
 ('eut2_iberia', 'Iberia', 'iberia'),
 ('eut2_balkan_w', 'West Balkans', 'west-balkans'),
 ('eut2_greece', 'Greece', 'greece');

-- La web es bilingüe (es/en): los nombres visibles tienen columna en inglés.
ALTER TABLE countries ADD COLUMN slug VARCHAR(60) NULL, ADD COLUMN name_en VARCHAR(60) NULL;
ALTER TABLE cities ADD COLUMN lat DECIMAL(8,5) NULL, ADD COLUMN lon DECIMAL(8,5) NULL, ADD COLUMN slug VARCHAR(60) NULL,
    ADD COLUMN name_en VARCHAR(60) NULL;
ALTER TABLE license_types ADD COLUMN name_en VARCHAR(80) NULL;

INSERT INTO countries (code, name, dlc) VALUES
 ('uk', 'Reino Unido', NULL), ('netherlands', 'Países Bajos', NULL), ('belgium', 'Bélgica', NULL),
 ('luxembourg', 'Luxemburgo', NULL), ('switzerland', 'Suiza', NULL), ('austria', 'Austria', NULL),
 ('czech', 'Chequia', NULL), ('poland', 'Polonia', NULL), ('italy', 'Italia', NULL),
 ('hungary', 'Hungría', 'eut2_east'), ('slovakia', 'Eslovaquia', 'eut2_east'),
 ('denmark', 'Dinamarca', 'eut2_north'), ('norway', 'Noruega', 'eut2_north'), ('sweden', 'Suecia', 'eut2_north'),
 ('finland', 'Finlandia', 'eut2_balt'), ('estonia', 'Estonia', 'eut2_balt'), ('latvia', 'Letonia', 'eut2_balt'),
 ('lithuania', 'Lituania', 'eut2_balt'), ('romania', 'Rumanía', 'eut2_blkss'), ('bulgaria', 'Bulgaria', 'eut2_blkss'),
 ('turkey', 'Turquía', 'eut2_blkss'), ('greece', 'Grecia', 'eut2_greece'), ('croatia', 'Croacia', 'eut2_balkan_w'),
 ('serbia', 'Serbia', 'eut2_balkan_w'), ('bosnia', 'Bosnia y Herzegovina', 'eut2_balkan_w');

-- Francia e Italia tienen ciudades en el mapa base; el DLC va por ciudad.
UPDATE countries SET dlc = NULL WHERE code IN ('france', 'italy');

INSERT INTO cities (code, name, country_code, dlc) VALUES
 ('sevilla', 'Sevilla', 'spain', 'eut2_iberia'), ('bilbao', 'Bilbao', 'spain', 'eut2_iberia'),
 ('zaragoza', 'Zaragoza', 'spain', 'eut2_iberia'), ('malaga', 'Málaga', 'spain', 'eut2_iberia'),
 ('a_coruna', 'A Coruña', 'spain', 'eut2_iberia'), ('valladolid', 'Valladolid', 'spain', 'eut2_iberia'),
 ('murcia', 'Murcia', 'spain', 'eut2_iberia'), ('porto', 'Oporto', 'portugal', 'eut2_iberia'),
 ('faro', 'Faro', 'portugal', 'eut2_iberia'),
 ('paris', 'París', 'france', NULL), ('calais', 'Calais', 'france', NULL), ('lille', 'Lille', 'france', NULL),
 ('reims', 'Reims', 'france', NULL), ('metz', 'Metz', 'france', NULL), ('strasbourg', 'Estrasburgo', 'france', NULL),
 ('dijon', 'Dijon', 'france', NULL), ('marseille', 'Marsella', 'france', 'eut2_fr'),
 ('bordeaux', 'Burdeos', 'france', 'eut2_fr'), ('toulouse', 'Toulouse', 'france', 'eut2_fr'),
 ('nantes', 'Nantes', 'france', 'eut2_fr'), ('montpellier', 'Montpellier', 'france', 'eut2_fr'),
 ('nice', 'Niza', 'france', 'eut2_fr'),
 ('hamburg', 'Hamburgo', 'germany', NULL), ('munchen', 'Múnich', 'germany', NULL),
 ('frankfurt', 'Fráncfort', 'germany', NULL), ('koln', 'Colonia', 'germany', NULL),
 ('dortmund', 'Dortmund', 'germany', NULL), ('hannover', 'Hannover', 'germany', NULL),
 ('leipzig', 'Leipzig', 'germany', NULL), ('dresden', 'Dresde', 'germany', NULL),
 ('nurnberg', 'Núremberg', 'germany', NULL), ('stuttgart', 'Stuttgart', 'germany', NULL),
 ('bremen', 'Bremen', 'germany', NULL),
 ('london', 'Londres', 'uk', NULL), ('birmingham', 'Birmingham', 'uk', NULL),
 ('manchester', 'Mánchester', 'uk', NULL), ('glasgow', 'Glasgow', 'uk', NULL),
 ('amsterdam', 'Ámsterdam', 'netherlands', NULL), ('rotterdam', 'Róterdam', 'netherlands', NULL),
 ('groningen', 'Groninga', 'netherlands', NULL), ('brussel', 'Bruselas', 'belgium', NULL),
 ('liege', 'Lieja', 'belgium', NULL), ('luxembourg', 'Luxemburgo', 'luxembourg', NULL),
 ('zurich', 'Zúrich', 'switzerland', NULL), ('bern', 'Berna', 'switzerland', NULL),
 ('geneve', 'Ginebra', 'switzerland', NULL), ('wien', 'Viena', 'austria', NULL),
 ('salzburg', 'Salzburgo', 'austria', NULL), ('linz', 'Linz', 'austria', NULL),
 ('graz', 'Graz', 'austria', NULL), ('innsbruck', 'Innsbruck', 'austria', NULL),
 ('praha', 'Praga', 'czech', NULL), ('brno', 'Brno', 'czech', NULL), ('ostrava', 'Ostrava', 'czech', NULL),
 ('wroclaw', 'Breslavia', 'poland', NULL), ('poznan', 'Poznań', 'poland', NULL),
 ('szczecin', 'Szczecin', 'poland', NULL), ('warszawa', 'Varsovia', 'poland', 'eut2_east'),
 ('krakow', 'Cracovia', 'poland', 'eut2_east'), ('gdansk', 'Gdansk', 'poland', 'eut2_east'),
 ('lodz', 'Łódź', 'poland', 'eut2_east'), ('budapest', 'Budapest', 'hungary', 'eut2_east'),
 ('debrecen', 'Debrecen', 'hungary', 'eut2_east'), ('bratislava', 'Bratislava', 'slovakia', 'eut2_east'),
 ('kosice', 'Košice', 'slovakia', 'eut2_east'),
 ('milano', 'Milán', 'italy', NULL), ('torino', 'Turín', 'italy', NULL), ('verona', 'Verona', 'italy', NULL),
 ('venezia', 'Venecia', 'italy', NULL), ('roma', 'Roma', 'italy', 'eut2_it'), ('napoli', 'Nápoles', 'italy', 'eut2_it'),
 ('bologna', 'Bolonia', 'italy', 'eut2_it'), ('firenze', 'Florencia', 'italy', 'eut2_it'),
 ('genova', 'Génova', 'italy', 'eut2_it'), ('bari', 'Bari', 'italy', 'eut2_it'),
 ('kobenhavn', 'Copenhague', 'denmark', 'eut2_north'), ('aarhus', 'Aarhus', 'denmark', 'eut2_north'),
 ('oslo', 'Oslo', 'norway', 'eut2_north'), ('bergen', 'Bergen', 'norway', 'eut2_north'),
 ('stockholm', 'Estocolmo', 'sweden', 'eut2_north'), ('goteborg', 'Gotemburgo', 'sweden', 'eut2_north'),
 ('malmo', 'Malmö', 'sweden', 'eut2_north'),
 ('helsinki', 'Helsinki', 'finland', 'eut2_balt'), ('turku', 'Turku', 'finland', 'eut2_balt'),
 ('tallinn', 'Tallin', 'estonia', 'eut2_balt'), ('riga', 'Riga', 'latvia', 'eut2_balt'),
 ('vilnius', 'Vilna', 'lithuania', 'eut2_balt'), ('kaunas', 'Kaunas', 'lithuania', 'eut2_balt'),
 ('bucuresti', 'Bucarest', 'romania', 'eut2_blkss'), ('cluj_napoca', 'Cluj-Napoca', 'romania', 'eut2_blkss'),
 ('constanta', 'Constanza', 'romania', 'eut2_blkss'), ('sofia', 'Sofía', 'bulgaria', 'eut2_blkss'),
 ('varna', 'Varna', 'bulgaria', 'eut2_blkss'), ('istanbul', 'Estambul', 'turkey', 'eut2_blkss'),
 ('athens', 'Atenas', 'greece', 'eut2_greece'), ('thessaloniki', 'Salónica', 'greece', 'eut2_greece'),
 ('zagreb', 'Zagreb', 'croatia', 'eut2_balkan_w'), ('split', 'Split', 'croatia', 'eut2_balkan_w'),
 ('beograd', 'Belgrado', 'serbia', 'eut2_balkan_w'), ('sarajevo', 'Sarajevo', 'bosnia', 'eut2_balkan_w');

-- Coordenadas (lat, lon) y nombre en inglés de cada ciudad.
CREATE TEMPORARY TABLE tmp_coords (code VARCHAR(16) PRIMARY KEY, lat DECIMAL(8,5), lon DECIMAL(8,5), name_en VARCHAR(60))
    DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO tmp_coords VALUES
 ('valencia',39.4699,-0.3763,'Valencia'),('madrid',40.4168,-3.7038,'Madrid'),('barcelona',41.3874,2.1686,'Barcelona'),('lisboa',38.7223,-9.1393,'Lisbon'),
 ('lyon',45.7640,4.8357,'Lyon'),('berlin',52.5200,13.4050,'Berlin'),('sevilla',37.3891,-5.9845,'Seville'),('bilbao',43.2630,-2.9350,'Bilbao'),
 ('zaragoza',41.6488,-0.8891,'Zaragoza'),('malaga',36.7213,-4.4214,'Málaga'),('a_coruna',43.3623,-8.4115,'A Coruña'),('valladolid',41.6523,-4.7245,'Valladolid'),
 ('murcia',37.9922,-1.1307,'Murcia'),('porto',41.1579,-8.6291,'Porto'),('faro',37.0194,-7.9322,'Faro'),('paris',48.8566,2.3522,'Paris'),
 ('calais',50.9513,1.8587,'Calais'),('lille',50.6292,3.0573,'Lille'),('reims',49.2583,4.0317,'Reims'),('metz',49.1193,6.1757,'Metz'),
 ('strasbourg',48.5734,7.7521,'Strasbourg'),('dijon',47.3220,5.0415,'Dijon'),('marseille',43.2965,5.3698,'Marseille'),('bordeaux',44.8378,-0.5792,'Bordeaux'),
 ('toulouse',43.6047,1.4442,'Toulouse'),('nantes',47.2184,-1.5536,'Nantes'),('montpellier',43.6108,3.8767,'Montpellier'),('nice',43.7102,7.2620,'Nice'),
 ('hamburg',53.5511,9.9937,'Hamburg'),('munchen',48.1351,11.5820,'Munich'),('frankfurt',50.1109,8.6821,'Frankfurt'),('koln',50.9375,6.9603,'Cologne'),
 ('dortmund',51.5136,7.4653,'Dortmund'),('hannover',52.3759,9.7320,'Hanover'),('leipzig',51.3397,12.3731,'Leipzig'),('dresden',51.0504,13.7373,'Dresden'),
 ('nurnberg',49.4521,11.0767,'Nuremberg'),('stuttgart',48.7758,9.1829,'Stuttgart'),('bremen',53.0793,8.8017,'Bremen'),('london',51.5072,-0.1276,'London'),
 ('birmingham',52.4862,-1.8904,'Birmingham'),('manchester',53.4808,-2.2426,'Manchester'),('glasgow',55.8642,-4.2518,'Glasgow'),('amsterdam',52.3676,4.9041,'Amsterdam'),
 ('rotterdam',51.9244,4.4777,'Rotterdam'),('groningen',53.2194,6.5665,'Groningen'),('brussel',50.8503,4.3517,'Brussels'),('liege',50.6326,5.5797,'Liège'),
 ('luxembourg',49.6116,6.1319,'Luxembourg'),('zurich',47.3769,8.5417,'Zurich'),('bern',46.9480,7.4474,'Bern'),('geneve',46.2044,6.1432,'Geneva'),
 ('wien',48.2082,16.3738,'Vienna'),('salzburg',47.8095,13.0550,'Salzburg'),('linz',48.3069,14.2858,'Linz'),('graz',47.0707,15.4395,'Graz'),
 ('innsbruck',47.2692,11.4041,'Innsbruck'),('praha',50.0755,14.4378,'Prague'),('brno',49.1951,16.6068,'Brno'),('ostrava',49.8209,18.2625,'Ostrava'),
 ('wroclaw',51.1079,17.0385,'Wrocław'),('poznan',52.4064,16.9252,'Poznań'),('szczecin',53.4285,14.5528,'Szczecin'),('warszawa',52.2297,21.0122,'Warsaw'),
 ('krakow',50.0647,19.9450,'Kraków'),('gdansk',54.3520,18.6466,'Gdańsk'),('lodz',51.7592,19.4560,'Łódź'),('budapest',47.4979,19.0402,'Budapest'),
 ('debrecen',47.5316,21.6273,'Debrecen'),('bratislava',48.1486,17.1077,'Bratislava'),('kosice',48.7164,21.2611,'Košice'),('milano',45.4642,9.1900,'Milan'),
 ('torino',45.0703,7.6869,'Turin'),('verona',45.4384,10.9916,'Verona'),('venezia',45.4408,12.3155,'Venice'),('roma',41.9028,12.4964,'Rome'),
 ('napoli',40.8518,14.2681,'Naples'),('bologna',44.4949,11.3426,'Bologna'),('firenze',43.7696,11.2558,'Florence'),('genova',44.4056,8.9463,'Genoa'),
 ('bari',41.1171,16.8719,'Bari'),('kobenhavn',55.6761,12.5683,'Copenhagen'),('aarhus',56.1629,10.2039,'Aarhus'),('oslo',59.9139,10.7522,'Oslo'),
 ('bergen',60.3913,5.3221,'Bergen'),('stockholm',59.3293,18.0686,'Stockholm'),('goteborg',57.7089,11.9746,'Gothenburg'),('malmo',55.6050,13.0038,'Malmö'),
 ('helsinki',60.1699,24.9384,'Helsinki'),('turku',60.4518,22.2666,'Turku'),('tallinn',59.4370,24.7536,'Tallinn'),('riga',56.9496,24.1052,'Riga'),
 ('vilnius',54.6872,25.2797,'Vilnius'),('kaunas',54.8985,23.9036,'Kaunas'),('bucuresti',44.4268,26.1025,'Bucharest'),('cluj_napoca',46.7712,23.6236,'Cluj-Napoca'),
 ('constanta',44.1598,28.6348,'Constanța'),('sofia',42.6977,23.3219,'Sofia'),('varna',43.2141,27.9147,'Varna'),('istanbul',41.0082,28.9784,'Istanbul'),
 ('athens',37.9838,23.7275,'Athens'),('thessaloniki',40.6401,22.9444,'Thessaloniki'),('zagreb',45.8150,15.9819,'Zagreb'),('split',43.5081,16.4402,'Split'),
 ('beograd',44.7866,20.4489,'Belgrade'),('sarajevo',43.8563,18.4131,'Sarajevo');
UPDATE cities c JOIN tmp_coords t ON t.code = c.code SET c.lat = t.lat, c.lon = t.lon, c.name_en = t.name_en;
UPDATE cities SET name_en = name WHERE name_en IS NULL;
DROP TEMPORARY TABLE tmp_coords;

UPDATE countries SET name_en = CASE code
 WHEN 'spain' THEN 'Spain'
 WHEN 'portugal' THEN 'Portugal'
 WHEN 'france' THEN 'France'
 WHEN 'germany' THEN 'Germany'
 WHEN 'uk' THEN 'United Kingdom'
 WHEN 'netherlands' THEN 'Netherlands'
 WHEN 'belgium' THEN 'Belgium'
 WHEN 'luxembourg' THEN 'Luxembourg'
 WHEN 'switzerland' THEN 'Switzerland'
 WHEN 'austria' THEN 'Austria'
 WHEN 'czech' THEN 'Czechia'
 WHEN 'poland' THEN 'Poland'
 WHEN 'italy' THEN 'Italy'
 WHEN 'hungary' THEN 'Hungary'
 WHEN 'slovakia' THEN 'Slovakia'
 WHEN 'denmark' THEN 'Denmark'
 WHEN 'norway' THEN 'Norway'
 WHEN 'sweden' THEN 'Sweden'
 WHEN 'finland' THEN 'Finland'
 WHEN 'estonia' THEN 'Estonia'
 WHEN 'latvia' THEN 'Latvia'
 WHEN 'lithuania' THEN 'Lithuania'
 WHEN 'romania' THEN 'Romania'
 WHEN 'bulgaria' THEN 'Bulgaria'
 WHEN 'turkey' THEN 'Türkiye'
 WHEN 'greece' THEN 'Greece'
 WHEN 'croatia' THEN 'Croatia'
 WHEN 'serbia' THEN 'Serbia'
 WHEN 'bosnia' THEN 'Bosnia and Herzegovina'
 ELSE name END;
UPDATE license_types SET name_en = CASE code
 WHEN 'C' THEN 'Category C licence' WHEN 'CE' THEN 'Category C+E licence' WHEN 'CAP' THEN 'Initial CPC'
 WHEN 'ADR_BASIC' THEN 'ADR basic' WHEN 'ADR_TANK' THEN 'ADR tanks' WHEN 'HEAVY' THEN 'Heavy cargo'
 WHEN 'LONG_DIST' THEN 'International haulage' ELSE name END;
UPDATE cities SET slug = REPLACE(code, '_', '-');
UPDATE countries SET slug = code;
ALTER TABLE cities MODIFY slug VARCHAR(60) NOT NULL, ADD UNIQUE KEY uq_city_slug (slug), ADD FOREIGN KEY (dlc) REFERENCES dlcs(code);
ALTER TABLE countries MODIFY slug VARCHAR(60) NOT NULL, ADD UNIQUE KEY uq_country_slug (slug), ADD FOREIGN KEY (dlc) REFERENCES dlcs(code);

-- Un garaje por ciudad, todos en venta al empezar (precio del garaje pequeño del juego).
INSERT INTO garages (city_code, owner_company_id, size, price_cents)
SELECT code, NULL, 1, 18000000 FROM cities;

-- Idioma preferido del usuario (es/en).
ALTER TABLE users ADD COLUMN locale CHAR(2) NOT NULL DEFAULT 'es';

-- Progreso del conductor.
ALTER TABLE players
    ADD COLUMN driven_km INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN deliveries INT UNSIGNED NOT NULL DEFAULT 0;

-- Viajes del jugador en transporte público (o volviendo a casa).
CREATE TABLE player_trips (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id     BIGINT UNSIGNED NOT NULL,
    from_city     VARCHAR(16) NOT NULL,
    to_city       VARCHAR(16) NOT NULL,
    mode          ENUM('bus','train','plane') NOT NULL,
    distance_km   INT UNSIGNED NOT NULL,
    cost_cents    BIGINT NOT NULL,
    duration_min  INT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id),
    FOREIGN KEY (from_city) REFERENCES cities(code),
    FOREIGN KEY (to_city) REFERENCES cities(code),
    KEY ix_player (player_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de cargas para generar ofertas del sistema. Tarifa en céntimos por km, a calibrar.
CREATE TABLE cargo_types (
    code             VARCHAR(40) PRIMARY KEY,
    name             VARCHAR(80) NOT NULL,
    name_en          VARCHAR(80) NOT NULL,
    required_license VARCHAR(20) NOT NULL,
    rate_cents_km    INT UNSIGNED NOT NULL,
    mass_min_kg      INT UNSIGNED NOT NULL,
    mass_max_kg      INT UNSIGNED NOT NULL,
    FOREIGN KEY (required_license) REFERENCES license_types(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO cargo_types (code, name, name_en, required_license, rate_cents_km, mass_min_kg, mass_max_kg) VALUES
 ('furniture', 'Muebles', 'Furniture', 'C', 95, 3000, 9000),
 ('electronics', 'Electrónica', 'Electronics', 'C', 120, 2000, 7000),
 ('beverages', 'Bebidas', 'Beverages', 'C', 90, 5000, 11000),
 ('bakery', 'Panadería industrial', 'Industrial bakery goods', 'C', 100, 2000, 6000),
 ('pallets', 'Palés vacíos', 'Empty pallets', 'C', 80, 1500, 5000),
 ('frozen_food', 'Alimentos congelados', 'Frozen food', 'CE', 150, 10000, 22000),
 ('building_mat', 'Materiales de construcción', 'Building materials', 'CE', 130, 15000, 24000),
 ('car_parts', 'Recambios de automoción', 'Car parts', 'CE', 140, 8000, 18000),
 ('machinery', 'Maquinaria', 'Machinery', 'CE', 155, 12000, 24000),
 ('paper', 'Bobinas de papel', 'Paper rolls', 'CE', 125, 14000, 24000),
 ('chemicals', 'Productos químicos (ADR)', 'Chemicals (ADR)', 'ADR_BASIC', 210, 8000, 20000),
 ('fuel', 'Gasóleo en cisterna (ADR)', 'Diesel tanker (ADR)', 'ADR_TANK', 240, 18000, 26000),
 ('excavator', 'Excavadora (pesado)', 'Excavator (heavy)', 'HEAVY', 320, 30000, 45000);

ALTER TABLE jobs
    ADD COLUMN time_allowed_min INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN offer_expires_at DATETIME NULL,
    ADD COLUMN assigned_player_id BIGINT UNSIGNED NULL,
    ADD FOREIGN KEY (assigned_player_id) REFERENCES players(id);

-- Mercado de vehículos (concesionarios del sistema y, más adelante, venta entre jugadores).
CREATE TABLE vehicle_listings (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id  BIGINT UNSIGNED NOT NULL UNIQUE,
    seller_type ENUM('system','player','company') NOT NULL,
    seller_id   BIGINT UNSIGNED NULL,
    city_code   VARCHAR(16) NOT NULL,
    price_cents BIGINT NOT NULL,
    status      ENUM('active','sold','withdrawn') NOT NULL DEFAULT 'active',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    FOREIGN KEY (city_code) REFERENCES cities(code),
    KEY ix_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO vehicles (kind, model, plate, owner_type, owner_id, odometer_km, wear_engine, wear_cabin, wear_chassis, acquisition) VALUES
 ('truck', 'Volvo FH 2012', 'SYS-0001', 'dealer', NULL, 512000, 0.08, 0.05, 0.06, 'used'),
 ('truck', 'Scania R 2009', 'SYS-0002', 'dealer', NULL, 734000, 0.15, 0.12, 0.10, 'used'),
 ('truck', 'DAF XF 105', 'SYS-0003', 'dealer', NULL, 648000, 0.11, 0.07, 0.09, 'used'),
 ('truck', 'Mercedes-Benz Actros 2014', 'SYS-0004', 'dealer', NULL, 421000, 0.06, 0.04, 0.05, 'used'),
 ('truck', 'MAN TGX', 'SYS-0005', 'dealer', NULL, 580000, 0.10, 0.09, 0.07, 'used'),
 ('trailer', 'Semirremolque lona 13,6 m', 'SYS-T001', 'dealer', NULL, 390000, 0, 0.03, 0.05, 'used'),
 ('trailer', 'Semirremolque frigorífico', 'SYS-T002', 'dealer', NULL, 455000, 0, 0.04, 0.06, 'used');

INSERT INTO vehicle_listings (vehicle_id, seller_type, city_code, price_cents)
SELECT id, 'system',
       CASE plate WHEN 'SYS-0001' THEN 'valencia' WHEN 'SYS-0002' THEN 'madrid' WHEN 'SYS-0003' THEN 'rotterdam'
                  WHEN 'SYS-0004' THEN 'stuttgart' WHEN 'SYS-0005' THEN 'munchen' WHEN 'SYS-T001' THEN 'lyon' ELSE 'barcelona' END,
       CASE plate WHEN 'SYS-0001' THEN 5200000 WHEN 'SYS-0002' THEN 3900000 WHEN 'SYS-0003' THEN 4300000
                  WHEN 'SYS-0004' THEN 6100000 WHEN 'SYS-0005' THEN 4700000 WHEN 'SYS-T001' THEN 1800000 ELSE 3100000 END
FROM vehicles WHERE owner_type = 'dealer' AND plate LIKE 'SYS-%';

-- Plataforma: intentos de acceso para limitar fuerza bruta.
CREATE TABLE login_attempts (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash    CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_ip_time (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
