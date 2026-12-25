-- Precio del garaje pequeño (3 plazas) según lo que cuesta de verdad una nave industrial en cada ciudad,
-- en lugar de los 180.000 fijos del juego.
--   precio = 500 m² de nave × €/m² del país en una ciudad grande × factor de la ciudad, redondeado a 5.000
-- €/m²: anuncios de naves de segunda mano (Madrid ~1.200, Valencia ~700) y, para los demás países, la relación entre
-- renta y rentabilidad logística de Cushman & Wakefield (2026). Sin dato publicado, por comparación con países vecinos:
-- Islandia, bálticos, Rusia, Grecia, Turquía y los Balcanes salvo Bulgaria y Rumanía.
-- Factor: 2,5 Londres; 1,6 capital o gran metrópoli; 1 ciudad grande o puerto principal; 0,7 mediana; 0,5 el resto.
-- Los garajes que ya tienen dueño conservan en garages.price_cents lo que se pagó.

CREATE TEMPORARY TABLE tmp_sqm (country_code VARCHAR(16) PRIMARY KEY, eur_sqm INT NOT NULL)
    DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO tmp_sqm VALUES
 ('switzerland', 1900), ('norway', 1250), ('uk', 1100), ('germany', 900), ('netherlands', 900), ('denmark', 900),
 ('iceland', 900), ('sweden', 800), ('finland', 800), ('austria', 750), ('luxembourg', 750), ('spain', 700),
 ('france', 700), ('czech', 700), ('belgium', 650), ('italy', 550), ('slovenia', 550), ('portugal', 500),
 ('slovakia', 450), ('greece', 450), ('croatia', 450), ('estonia', 450), ('poland', 400), ('hungary', 400),
 ('latvia', 400), ('lithuania', 400), ('bulgaria', 350), ('serbia', 350), ('montenegro', 350), ('turkey', 350),
 ('romania', 300), ('russia', 300), ('albania', 250), ('bosnia', 250), ('kosovo', 250), ('macedonia', 250);

UPDATE cities c JOIN tmp_sqm s ON s.country_code = c.country_code
SET c.garage_price_cents = 100 * 5000 * ROUND(500 * s.eur_sqm * CASE
    WHEN c.code = 'london' THEN 2.5
    WHEN c.code IN (
        'madrid', 'barcelona', 'lisboa', 'paris', 'lyon', 'berlin', 'hamburg', 'munchen', 'frankfurt', 'koln',
        'dusseldorf', 'stuttgart', 'amsterdam', 'rotterdam', 'brussel', 'luxembourg', 'wien', 'zurich', 'geneve',
        'milano', 'roma', 'kobenhavn', 'oslo', 'stockholm', 'helsinki', 'reykjavik', 'praha', 'bratislava', 'warszawa',
        'budapest', 'bucuresti', 'sofia', 'athens', 'zagreb', 'ljubljana', 'beograd', 'sarajevo', 'podgorica', 'skopje',
        'tirane', 'prishtine', 'istanbul', 'tallinn', 'riga', 'vilnius', 'st_petersburg', 'birmingham', 'manchester'
    ) THEN 1.6
    WHEN c.code IN (
        'valencia', 'sevilla', 'zaragoza', 'malaga', 'bilbao', 'murcia', 'vigo', 'algeciras', 'tarragona', 'porto',
        'setubal', 'lille', 'marseille', 'nice', 'toulouse', 'bordeaux', 'nantes', 'strasbourg', 'montpellier',
        'rennes', 'le_havre', 'bremen', 'dortmund', 'dresden', 'duisburg', 'hannover', 'leipzig', 'mannheim',
        'nurnberg', 'eindhoven', 'antwerpen', 'liege', 'bern', 'graz', 'linz', 'salzburg', 'torino', 'genova',
        'bologna', 'firenze', 'napoli', 'verona', 'venezia', 'bari', 'palermo', 'catania', 'goteborg', 'malmo',
        'bergen', 'stavanger', 'trondheim', 'aarhus', 'tampere', 'turku', 'glasgow', 'edinburgh', 'liverpool',
        'sheffield', 'newcastle', 'cardiff', 'southampton', 'cambridge', 'felixstowe', 'brno', 'ostrava', 'kosice',
        'krakow', 'wroclaw', 'poznan', 'gdansk', 'katowice', 'lodz', 'szczecin', 'cluj_napoca', 'timisoara', 'iasi',
        'constanta', 'brasov', 'plovdiv', 'varna', 'thessaloniki', 'split', 'rijeka', 'novi_sad', 'kaunas',
        'klaipeda', 'koper', 'durres', 'kaliningrad'
    ) THEN 1.0
    WHEN c.code IN (
        'a_coruna', 'albacete', 'almeria', 'badajoz', 'burgos', 'cordoba', 'gijon', 'granada', 'huelva', 'leon',
        'lleida', 'pamplona', 'port_sagunt', 'salamanca', 'santander', 'valladolid', 'vila_real', 'coimbra', 'faro',
        'sines', 'calais', 'dijon', 'metz', 'reims', 'ajaccio', 'bayonne', 'brest', 'clermont_ferrand', 'la_rochelle',
        'le_mans', 'limoges', 'erfurt', 'kassel', 'kiel', 'magdeburg', 'osnabruck', 'rostock', 'groningen', 'innsbruck',
        'klagenfurt', 'trieste', 'ancona', 'cagliari', 'livorno', 'messina', 'parma', 'pescara', 'sassari', 'taranto',
        'terni', 'helsingborg', 'jonkoping', 'karlstad', 'linkoping', 'orebro', 'sodertalje', 'uppsala', 'vasteras',
        'vaxjo', 'gavle', 'umea', 'sundsvall', 'lulea', 'trelleborg', 'kristiansand', 'tromso', 'alesund', 'bodo',
        'aalborg', 'odense', 'esbjerg', 'lahti', 'oulu', 'kuopio', 'jyvaskyla', 'pori', 'vaasa', 'rovaniemi',
        'joensuu', 'aberdeen', 'plymouth', 'swansea', 'dover', 'grimsby', 'carlisle', 'debrecen', 'pecs', 'szeged',
        'bialystok', 'lublin', 'olsztyn', 'banska_bystrica', 'bacau', 'craiova', 'galati', 'pitesti', 'targu_mures',
        'burgas', 'ruse', 'pleven', 'patra', 'irakleio', 'larisa', 'ioannina', 'rodos', 'chania', 'kavala', 'osijek',
        'zadar', 'nis', 'kragujevac', 'banja_luka', 'tuzla', 'zenica', 'mostar', 'bitola', 'niksic', 'vlore', 'maribor',
        'tartu', 'parnu', 'daugavpils', 'liepaja', 'ventspils', 'panevezys', 'siauliai', 'pskov', 'vyborg', 'edirne',
        'tekirdag', 'keflavik', 'akureyri'
    ) THEN 0.7
    ELSE 0.5 END / 5000);

DROP TEMPORARY TABLE tmp_sqm;
