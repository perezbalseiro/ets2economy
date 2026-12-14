-- Código ISO 3166-1 alfa-2 de cada país (etiquetas del mapa y de las rutas).
ALTER TABLE countries ADD COLUMN iso2 CHAR(2) NULL;
UPDATE countries SET iso2 = CASE code
 WHEN 'spain' THEN 'ES' WHEN 'portugal' THEN 'PT' WHEN 'france' THEN 'FR' WHEN 'germany' THEN 'DE' WHEN 'uk' THEN 'GB'
 WHEN 'netherlands' THEN 'NL' WHEN 'belgium' THEN 'BE' WHEN 'luxembourg' THEN 'LU' WHEN 'switzerland' THEN 'CH'
 WHEN 'austria' THEN 'AT' WHEN 'czech' THEN 'CZ' WHEN 'poland' THEN 'PL' WHEN 'italy' THEN 'IT' WHEN 'hungary' THEN 'HU'
 WHEN 'slovakia' THEN 'SK' WHEN 'denmark' THEN 'DK' WHEN 'norway' THEN 'NO' WHEN 'sweden' THEN 'SE' WHEN 'finland' THEN 'FI'
 WHEN 'estonia' THEN 'EE' WHEN 'latvia' THEN 'LV' WHEN 'lithuania' THEN 'LT' WHEN 'romania' THEN 'RO' WHEN 'bulgaria' THEN 'BG'
 WHEN 'turkey' THEN 'TR' WHEN 'greece' THEN 'GR' WHEN 'croatia' THEN 'HR' WHEN 'serbia' THEN 'RS' WHEN 'bosnia' THEN 'BA'
 ELSE NULL END;
