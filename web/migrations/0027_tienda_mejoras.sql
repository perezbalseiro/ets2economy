-- Tienda de mejoras (petición de Jorge, 2026-12-25).

-- Color elegido por el jugador (RRGGBB) cuando la pintura montada es de color personalizado; si no, NULL.
ALTER TABLE vehicles ADD COLUMN paint_color CHAR(6) NULL;

-- Las configuraciones «_base» de la 0009 solo traían las piezas principales: sin ruedas, retrovisores ni manetas, el camión no
-- se puede llevar a la partida. Se completan con las piezas de serie del juego base que son compatibles.
-- El chasis 4x2a del Actros de 2009 solo encaja con la cabina Megaspace, y esta configuración lleva la baja.
UPDATE vehicle_configs SET parts = REPLACE(parts, 'chassis/4x2a', 'chassis/4x2c') WHERE code = 'mercedes_actros_base';
UPDATE vehicle_installed_parts ip JOIN vehicle_parts bad ON bad.id = ip.part_id AND bad.model_code = 'mercedes.actros' AND bad.code = 'chassis/4x2a'
    JOIN vehicle_installed_parts cab ON cab.vehicle_id = ip.vehicle_id AND cab.slot = 'cabin' JOIN vehicle_parts c ON c.id = cab.part_id AND c.code <> 'cabin/megaspace'
    JOIN vehicle_parts good ON good.model_code = 'mercedes.actros' AND good.code = 'chassis/4x2c' SET ip.part_id = good.id;

UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/shape1","accessory/doorstep/shape2","accessory/f_badge/stock","accessory/f_fender/stock","accessory/f_intake_cab/stock","accessory/f_mirror/shape1","accessory/f_wnd_frame/stock","accessory/mirror/shape1","accessory/r_bumper/stock","accessory/r_chs_cover/stock","accessory/r_mudflap/stock","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'daf_xf_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/paint","accessory/doorstep/plastic","accessory/f_bumper/paint","accessory/f_light_chs/stock","accessory/f_logo/stock","accessory/f_mirror/camera_plastic","accessory/mirror/camera_semi","accessory/r_fender/plastic","accessory/r_light/led_plastic","accessory/r_mudflap/logo","accessory/steering_w/black"]')
 WHERE code = 'daf_xf_electric_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/shape1","accessory/doorstep/shape4","accessory/f_mirror/shape1","accessory/mirror/shape3","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'iveco_hiway_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/shape1","accessory/doorstep/shape4","accessory/f_mirror/shape1","accessory/mirror/shape4","accessory/s_mirror/shape2","accessory/steering_w/standard"]')
 WHERE code = 'iveco_stralis_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/shape1","accessory/doorstep/shape1","accessory/f_mirror/shape2","accessory/mirror/shape2","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'man_tgx_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/cab_doorstep/shape1_bc","accessory/doorhndl/shape1","accessory/doorstep/shape1_bc","accessory/f_bumper/paint_b_c","accessory/f_light_chs/stock","accessory/f_logo/stock","accessory/f_mirror/shape1_long","accessory/f_wnd_frame/plastic","accessory/mirror/shape2","accessory/r_bumper/4x2_stock","accessory/r_fender/4x2_plastic","accessory/r_mudflap/stock","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'mercedes_actros_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/plastic","accessory/doorstep/stock","accessory/f_bumper/paint","accessory/f_light_top/stock","accessory/f_mirror/plastic","accessory/f_wnd_frame/plastic","accessory/mirror/plastic","accessory/r_bumper/standard_led","accessory/r_fender/4x2_plastic","accessory/r_mudflap/4x2_stock","accessory/s_mirror/plastic","accessory/steering_w/etech"]')
 WHERE code = 'renault_etech_t_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorstep/shape1","accessory/f_intake_chs/stock","accessory/f_mirror/shape1","accessory/mirror/shape1","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'renault_magnum_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/cab_doorstep/shape1","accessory/doorhndl/shape1","accessory/doorstep/shape1","accessory/f_mirror/shape2","accessory/mirror/shape1","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'renault_premium_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/shape1","accessory/doorstep/shape1","accessory/f_mirror/shape2","accessory/mirror/shape2","accessory/r_bumper/shape1","accessory/r_mudflap/r_mudflap","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'scania_r_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/stock_blk","accessory/doorstep/shape1","accessory/f_badge/stock","accessory/f_inlay_cab/stock","accessory/f_light_mid/stock","accessory/f_logo/stock","accessory/f_mirror/stock","accessory/f_wnd_frame/stock","accessory/intlight_bgr/stock","accessory/mirror/stock","accessory/r_bumper/stock_p","accessory/r_mudflap/shape1","accessory/s_mirror/stock","accessory/s_panel/stock","accessory/steering_w/wood"]')
 WHERE code = 'scania_s_2024e_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/shape1","accessory/doorstep/shape1","accessory/f_mirror/shape2","accessory/mirror/shape2","accessory/r_bumper/shape1","accessory/r_mudflap/r_mudflap","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'scania_streamline_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/shape1","accessory/doorstep/shape1","accessory/f_bumper/shape02","accessory/f_fender_cab/stock","accessory/f_inlay_chs/stock","accessory/f_intake_bar/stock","accessory/f_light_chs/stock","accessory/f_logo/stock","accessory/f_mirror/shape1","accessory/f_wnd_frame/stock","accessory/mirror/shape1","accessory/r_bumper/stock","accessory/r_fender/stock_4x","accessory/r_mudflap/stock","accessory/s_mirror/shape1","accessory/steering_w/standard"]')
 WHERE code = 'volvo_fh16_2012_base';
UPDATE vehicle_configs SET parts = JSON_MERGE_PRESERVE(parts, '["wheel/f_tire/1","wheel/f_disc/front_disc_02_matt_gray","wheel/f_hub/front_hub_01","wheel/f_nuts/front_nuts_01_steel","wheel/r_tire/1","wheel/r_disc/rear_disc_01_matt_gray","wheel/r_hub/rear_hub_01","wheel/r_nuts/rear_nuts_01_steel","accessory/doorhndl/stock","accessory/doorstep/shape1","accessory/f_bumper/stock","accessory/f_fender_cab/stock","accessory/f_inlay_chs/stock","accessory/f_intake_cab/stock","accessory/f_light_chs/stock","accessory/f_mirror/shape1","accessory/f_wnd_frame/stock","accessory/filter/stock","accessory/mirror/shape1","accessory/r_bumper/stock","accessory/r_fender/stock_4x","accessory/r_mudflap/stock","accessory/s_mirror/shape1","accessory/s_panel/stock","accessory/steering_w/standard"]')
 WHERE code = 'volvo_fh16_base';

UPDATE vehicle_configs c SET c.price_cents = (
    SELECT SUM(p.price_cents) FROM vehicle_parts p
    WHERE p.model_code IN (c.model_code, '_truck') AND JSON_CONTAINS(c.parts, JSON_QUOTE(p.code)))
WHERE c.code IN ('daf_xf_base', 'daf_xf_electric_base', 'iveco_hiway_base', 'iveco_stralis_base', 'man_tgx_base', 'mercedes_actros_base', 'renault_etech_t_base', 'renault_magnum_base', 'renault_premium_base', 'scania_r_base', 'scania_s_2024e_base', 'scania_streamline_base', 'volvo_fh16_2012_base', 'volvo_fh16_base');

-- Lo mismo en los vehículos que ya existen. Un hueco que ya tiene pieza no se toca (la clave es vehículo + hueco).
INSERT IGNORE INTO vehicle_installed_parts (vehicle_id, slot, part_id)
SELECT v.id, p.slot, p.id FROM vehicles v
JOIN vehicle_configs c ON c.model_code = v.model_code AND c.code IN ('daf_xf_base', 'daf_xf_electric_base', 'iveco_hiway_base', 'iveco_stralis_base', 'man_tgx_base', 'mercedes_actros_base', 'renault_etech_t_base', 'renault_magnum_base', 'renault_premium_base', 'scania_r_base', 'scania_s_2024e_base', 'scania_streamline_base', 'volvo_fh16_2012_base', 'volvo_fh16_base')
JOIN vehicle_parts p ON p.model_code IN (v.model_code, '_truck') AND JSON_CONTAINS(c.parts, JSON_QUOTE(p.code));
-- Los usados que el concesionario tiene a la venta suben en la misma proporción que su valor a nuevo: si no, se podrían comprar al
-- precio antiguo y revender al momento con ganancia.
UPDATE vehicle_listings l JOIN vehicles v ON v.id = l.vehicle_id JOIN (
    SELECT ip.vehicle_id, SUM(p.price_cents) AS total FROM vehicle_installed_parts ip JOIN vehicle_parts p ON p.id = ip.part_id GROUP BY ip.vehicle_id
) t ON t.vehicle_id = v.id SET l.price_cents = ROUND(l.price_cents * t.total / v.new_value_cents)
WHERE l.seller_type = 'system' AND l.status = 'active' AND v.new_value_cents > 0 AND t.total > v.new_value_cents;
UPDATE vehicles v JOIN (
    SELECT ip.vehicle_id, SUM(p.price_cents) AS total FROM vehicle_installed_parts ip JOIN vehicle_parts p ON p.id = ip.part_id GROUP BY ip.vehicle_id
) t ON t.vehicle_id = v.id SET v.new_value_cents = t.total;
