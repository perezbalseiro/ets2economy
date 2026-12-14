-- Los 7 vehículos de muestra del concesionario (migración 0003) no tenían modelo del catálogo ni piezas:
-- se retiran y el concesionario repone su stock de usados con vehículos del catálogo al abrir el mercado.
DELETE l FROM vehicle_listings l JOIN vehicles v ON v.id = l.vehicle_id
 WHERE v.owner_type = 'dealer' AND v.plate LIKE 'SYS-%' AND v.model_code IS NULL;
DELETE FROM vehicles WHERE owner_type = 'dealer' AND plate LIKE 'SYS-%' AND model_code IS NULL;
