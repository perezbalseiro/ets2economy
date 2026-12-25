-- Código de cada ciudad en ETS2 y si tiene garaje. Sacado de un guardado de ETS2 1.62.4 con todos los mapas menos Iceland.
-- El juego no deja empezar en una ciudad sin garaje («Garage spawn point not found! (granada)»): descarta la partida y pide otra.
-- Las de Iceland quedan sin garaje hasta poder comprobarlas.
ALTER TABLE cities
    ADD COLUMN game_code VARCHAR(16) NULL,
    ADD COLUMN has_garage TINYINT(1) NOT NULL DEFAULT 0;

CREATE TEMPORARY TABLE tmp_game_code (code VARCHAR(16) PRIMARY KEY, game_code VARCHAR(16) NOT NULL)
    DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO tmp_game_code VALUES
 ('clermont_ferrand', 'clermont'), ('la_rochelle', 'larochelle'), ('le_havre', 'lehavre'), ('le_mans', 'lemans'),
 ('l_ile_rousse', 'lile_rousse'), ('porto_vecchio', 'porto_vecchi'), ('st_alban', 'alban'), ('st_laurent',
 'laurent'), ('villa_s_giovanni', 'sangiovanni'), ('vila_real', 'villarreal'), ('antwerpen', 'antwerp'), ('praha',
 'prague'), ('banska_bystrica', 'bystrica'), ('frederikshavn', 'frederikshv'), ('vasteras', 'vasteraas'),
 ('st_petersburg', 'petersburg'), ('veliko_tarnovo', 'veli_tarnovo'), ('irakleio', 'heraklion'), ('larisa',
 'larissa'), ('mytilini', 'mitilini'), ('patra', 'patras'), ('rodos', 'rhodes'), ('prishtine', 'pristina'),
 ('tirane', 'tirana');
UPDATE cities c LEFT JOIN tmp_game_code t ON t.code = c.code SET c.game_code = COALESCE(t.game_code, c.code);
DROP TEMPORARY TABLE tmp_game_code;
ALTER TABLE cities MODIFY game_code VARCHAR(16) NOT NULL, ADD UNIQUE KEY uq_city_game_code (game_code);

UPDATE cities SET has_garage = 1 WHERE game_code IN (
    'a_coruna', 'aalborg', 'aarhus', 'aberdeen', 'ajaccio', 'albacete', 'alesund', 'algeciras', 'almeria',
    'amsterdam', 'ancona', 'athens', 'banja_luka', 'barcelona', 'bari', 'bastia', 'beograd', 'bergen', 'berlin',
    'bern', 'bialystok', 'bilbao', 'birmingham', 'bodo', 'bologna', 'bordeaux', 'brasov', 'bratislava', 'bremen',
    'brest', 'brno', 'brussel', 'bucuresti', 'budapest', 'burgas', 'burgos', 'bystrica', 'cagliari', 'calais',
    'calvi', 'cambridge', 'cardiff', 'carlisle', 'catania', 'catanzaro', 'clermont', 'cluj_napoca', 'coimbra',
    'constanta', 'cordoba', 'craiova', 'daugavpils', 'debrecen', 'dijon', 'dortmund', 'dover', 'dresden',
    'duisburg', 'dusseldorf', 'edinburgh', 'edirne', 'erfurt', 'felixstowe', 'firenze', 'frankfurt', 'galati',
    'gdansk', 'geneve', 'genova', 'glasgow', 'goteborg', 'graz', 'grimsby', 'groningen', 'hamburg', 'hannover',
    'helsingborg', 'helsinki', 'iasi', 'innsbruck', 'istanbul', 'jonkoping', 'jyvaskyla', 'kalamata',
    'kaliningrad', 'kalmar', 'karlskrona', 'karlstad', 'kassel', 'katowice', 'kaunas', 'kiel', 'klagenfurt',
    'klaipeda', 'kobenhavn', 'koln', 'kosice', 'kotka', 'kouvola', 'kragujevac', 'krakow', 'kristiansand',
    'kuopio', 'lahti', 'lamia', 'larochelle', 'lehavre', 'leipzig', 'lemans', 'liege', 'liepaja', 'lille',
    'limoges', 'linkoping', 'linz', 'lisboa', 'liverpool', 'livorno', 'ljubljana', 'lodz', 'london', 'lublin',
    'luga', 'lulea', 'luxembourg', 'lyon', 'madrid', 'magdeburg', 'malaga', 'malmo', 'manchester', 'mannheim',
    'maribor', 'marseille', 'messina', 'metz', 'milano', 'montpellier', 'munchen', 'murcia', 'nantes', 'napoli',
    'newcastle', 'nice', 'novi_sad', 'nurnberg', 'odense', 'olbia', 'olsztyn', 'orebro', 'oslo', 'osnabruck',
    'ostersund', 'ostrava', 'oulu', 'palermo', 'panevezys', 'paris', 'parnu', 'patras', 'pecs', 'pescara',
    'petersburg', 'pitesti', 'pleven', 'plovdiv', 'plymouth', 'podgorica', 'pori', 'porto', 'poznan', 'prague',
    'pristina', 'pskov', 'reims', 'rennes', 'rezekne', 'riga', 'rijeka', 'roma', 'rostock', 'rotterdam',
    'rovaniemi', 'ruse', 'salamanca', 'salzburg', 'sarajevo', 'sassari', 'sevilla', 'sheffield', 'siauliai',
    'skopje', 'sofia', 'southampton', 'split', 'stavanger', 'stockholm', 'strasbourg', 'stuttgart', 'swansea',
    'szczecin', 'szeged', 'tallinn', 'tampere', 'taranto', 'targu_mures', 'tartu', 'tekirdag', 'thessaloniki',
    'timisoara', 'tirana', 'torino', 'toulouse', 'tromso', 'trondheim', 'turku', 'umea', 'uppsala', 'valencia',
    'valladolid', 'valmiera', 'varna', 'vasteraas', 'vaxjo', 'venezia', 'verona', 'vigo', 'vilnius', 'warszawa',
    'wien', 'wroclaw', 'zagreb', 'zaragoza', 'zurich'
);
