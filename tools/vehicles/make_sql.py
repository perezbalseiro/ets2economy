# Genera la migración SQL con el catálogo de vehículos a partir de catalog.json (build_catalog.py).
# Uso: python3 make_sql.py catalog.json ../../web/migrations/0009_catalogo_vehiculos.sql
import json, sys, re

cat = json.load(open(sys.argv[1]))
out = open(sys.argv[2], 'w', encoding='utf-8')

BRANDS = {'daf': 'DAF', 'iveco': 'Iveco', 'man': 'MAN', 'mercedes': 'Mercedes-Benz', 'renault': 'Renault Trucks',
          'scania': 'Scania', 'volvo': 'Volvo', 'feldbinder': 'Feldbinder', 'kassbohrer': 'Kässbohrer', 'kogel': 'Kögel',
          'krone': 'Krone', 'schmitz': 'Schmitz Cargobull', 'schwmuller': 'Schwarzmüller', 'scs': 'Genérico',
          'tirsan': 'Tırsan', 'wielton': 'Wielton'}
BRANDS_EN = dict(BRANDS, scs='Generic')
# Nombre comercial (es, en). Los modelos sin configuración de concesionario en el juego solo se venden usados.
TRUCKS = {
    'daf.2021': 'XF / XG / XG+ (2021)', 'daf.xd': 'XD', 'daf.xf': 'XF 105', 'daf.xf_electric': 'XF Electric',
    'daf.xf_euro6': 'XF Euro 6', 'iveco.hiway': 'Stralis Hi-Way', 'iveco.stralis': 'Stralis', 'iveco.sway': 'S-Way',
    'man.tgx': 'TGX (2007)', 'man.tgx_2020': 'TGX (2020)', 'man.tgx_euro6': 'TGX Euro 6',
    'mercedes.actros': 'Actros (2009)', 'mercedes.actros2014': 'Actros (2014)', 'renault.etech_t': 'E-Tech T',
    'renault.magnum': 'Magnum', 'renault.premium': 'Premium', 'renault.t': 'T', 'scania.r': 'R (2009)',
    'scania.r_2016': 'R (2016)', 'scania.s_2016': 'S (2016)', 'scania.s_2024e': 'S 2024E', 'scania.streamline': 'Streamline',
    'volvo.fh16': 'FH16 (2009)', 'volvo.fh16_2012': 'FH (2012)', 'volvo.fh_2021': 'FH (2021)', 'volvo.fh_2024': 'FH Aero (2024)',
}
ELECTRIC = {'daf.xf_electric', 'renault.etech_t', 'scania.s_2024e'}
TRAILERS = {
    'feldbinder.eut': ('EUT silo', 'EUT silo'), 'feldbinder.kip': ('KIP silo basculante', 'KIP tipping silo'),
    'feldbinder.tsaadr': ('TSA cisterna ADR', 'TSA ADR tanker'), 'feldbinder.tsalm': ('TSA cisterna alimentaria', 'TSA food tanker'),
    'kassbohrer.sbt': ('K.SBT cisterna de granel', 'K.SBT bulk tanker'), 'kassbohrer.scs': ('K.SCS lona', 'K.SCS curtainsider'),
    'kassbohrer.scx': ('K.SCX lona', 'K.SCX curtainsider'), 'kassbohrer.shg': ('K.SHG portacontenedores', 'K.SHG container chassis'),
    'kassbohrer.sla': ('K.SLA góndola', 'K.SLA lowbed'), 'kassbohrer.sll': ('K.SLL portacontenedores bajo', 'K.SLL low container carrier'),
    'kassbohrer.stc': ('K.STC cisterna', 'K.STC tanker'), 'kogel.cargo': ('Cargo lona', 'Cargo curtainsider'),
    'kogel.cool': ('Cool frigorífico', 'Cool reefer'), 'kogel.kipper': ('Kipper volquete', 'Kipper tipper'),
    'kogel.port': ('Port portacontenedores', 'Port container chassis'), 'krone.boxliner': ('Box Liner portacontenedores', 'Box Liner container chassis'),
    'krone.coolliner': ('Cool Liner frigorífico', 'Cool Liner reefer'), 'krone.dryliner': ('Dry Liner furgón', 'Dry Liner dry van'),
    'krone.paperliner': ('Paper Liner lona papel', 'Paper Liner paper curtainsider'), 'krone.profiliner': ('Profi Liner lona', 'Profi Liner curtainsider'),
    'krone.profilinerbm': ('Profi Liner Building', 'Profi Liner Building'), 'krone.profilinerhd': ('Profi Liner HD', 'Profi Liner HD'),
    'schmitz.sbo': ('S.BO Express furgón', 'S.BO Express box'), 'schmitz.scs': ('S.CS lona', 'S.CS curtainsider'),
    'schmitz.ski': ('S.KI volquete', 'S.KI tipper'), 'schmitz.sko': ('S.KO frigorífico', 'S.KO reefer'),
    'schwmuller.cisternfood': ('Cisterna alimentaria', 'Food tanker'), 'schwmuller.curtain': ('Lona', 'Curtainsider'),
    'schwmuller.lowloader': ('Plataforma baja', 'Lowloader'), 'schwmuller.reefer': ('Frigorífico', 'Reefer'),
    'schwmuller.slidepost': ('Teleros y columnas', 'Slide post'),
    'scs.box': ('Caja (lona, furgón, frigorífico)', 'Box (curtain, dry van, reefer)'), 'scs.chemtank': ('Cisterna de químicos', 'Chemical tanker'),
    'scs.dumper': ('Volquete', 'Dumper'), 'scs.flatbed': ('Plataforma', 'Flatbed'), 'scs.foodtank': ('Cisterna alimentaria', 'Food tanker'),
    'scs.fueltank': ('Cisterna de combustible', 'Fuel tanker'), 'scs.gastank': ('Cisterna de gas', 'Gas tanker'),
    'scs.gooseneck': ('Portacontenedores', 'Container carrier'), 'scs.livestock': ('Ganado', 'Livestock'),
    'scs.log': ('Forestal', 'Log trailer'), 'scs.lowbed': ('Cama baja', 'Lowbed'), 'scs.lowloader': ('Plataforma baja', 'Lowloader'),
    'scs.silo': ('Silo', 'Silo'), 'tirsan.scs': ('T.SCS lona', 'T.SCS curtainsider'), 'tirsan.shf': ('T.SHF portacontenedores', 'T.SHF container chassis'),
    'tirsan.shg': ('T.SHG portacontenedores', 'T.SHG container chassis'), 'tirsan.sks': ('T.SKS volquete', 'T.SKS tipper'),
    'tirsan.spl': ('T.SPL plataforma', 'T.SPL platform'), 'tirsan.sri': ('T.SRI frigorífico', 'T.SRI reefer'),
    'wielton.bulkm': ('Bulk Master', 'Bulk Master'), 'wielton.containerm': ('Container Master', 'Container Master'),
    'wielton.curtainm': ('Curtain Master', 'Curtain Master'), 'wielton.dropsidem': ('Dropside Master', 'Dropside Master'),
    'wielton.drym': ('Dry Master', 'Dry Master'), 'wielton.scrapm': ('Scrap Master', 'Scrap Master'),
    'wielton.strongm': ('Strong Master', 'Strong Master'), 'wielton.weightm': ('Weight Master', 'Weight Master'),
}
DLC_KIND = {'dlc_actros_tuning': 'tuning', 'dlc_daf_tuning_pack': 'tuning', 'dlc_dragon': 'tuning', 'dlc_dutch_style': 'tuning',
            'dlc_hs_schoch': 'tuning', 'dlc_mighty_griffin': 'tuning', 'dlc_raven': 'tuning', 'dlc_renault_t_tuning': 'tuning',
            'dlc_volvo_tuning_pack': 'tuning', 'dlc_toys': 'tuning', 'dlc_pcg': 'tuning', 'dlc_goodyear': 'wheels',
            'dlc_michelin': 'wheels', 'dlc_rims': 'wheels', 'dlc_metallics': 'paint', 'dlc_metallics2': 'paint',
            'dlc_farm_machinery': 'cargo', 'dlc_forest_harvesting': 'cargo', 'dlc_krone_agriculture': 'cargo',
            'dlc_heavy_cargo': 'cargo', 'dlc_oversize': 'cargo', 'dlc_trailers': 'cargo'}
MANIFEST_ID = {'dlc_actros_tuning': 'eut2_actros_tuning', 'dlc_daf_2021': 'eut2_daf_21', 'dlc_daf_tuning_pack': 'eut2_dafpack',
    'dlc_daf_xd': 'eut2_daf_xd', 'dlc_daf_xf_electric': 'eut2_daf_xfe', 'dlc_dragon': 'eut2_dragon', 'dlc_dutch_style': 'eut2_dtchstl',
    'dlc_farm_machinery': 'eut2_farm', 'dlc_feldbinder': 'eut2_ffb', 'dlc_forest_harvesting': 'eut2_forest', 'dlc_goodyear': 'eut2_goodyear',
    'dlc_heavy_cargo': 'eut2_heavy_cargo', 'dlc_hs_schoch': 'eut2_schoch', 'dlc_iveco_sway': 'eut2_ivc_sway', 'dlc_kassbohrer': 'eut2_kassboh',
    'dlc_kogel': 'eut2_kogel', 'dlc_krone': 'eut2_krone', 'dlc_krone_agriculture': 'eut2_kronea', 'dlc_man_tgx_2020': 'eut2_man_tgx',
    'dlc_metallics': 'eut2_metallics', 'dlc_metallics2': 'eut2_metallics2', 'dlc_michelin': 'eut2_michelin',
    'dlc_mighty_griffin': 'eut2_mighty_griffin', 'dlc_oversize': 'eut2_oversize', 'dlc_pcg': 'eut2_pcg', 'dlc_raven': 'eut2_raven',
    'dlc_renault_etech_t': 'eut2_retecht', 'dlc_renault_t_tuning': 'eut2_renttun', 'dlc_rims': 'eut2_rims',
    'dlc_scania_s_2024e': 'eut2_scans24e', 'dlc_schmitz': 'eut2_schmitz', 'dlc_schwarzmuller': 'eut2_schwarzmuller',
    'dlc_tirsan': 'eut2_tirs', 'dlc_toys': 'eut2_toys', 'dlc_trailers': 'eut2_trailers', 'dlc_volvo_fh_2021': 'eut2_vlvfh5',
    'dlc_volvo_fh_2024': 'eut2_vlvfh6', 'dlc_volvo_tuning_pack': 'eut2_fhpack', 'dlc_wielton': 'eut2_wiel'}
TRUCK_DLC = {'dlc_daf_2021', 'dlc_daf_xd', 'dlc_daf_xf_electric', 'dlc_iveco_sway', 'dlc_man_tgx_2020', 'dlc_renault_etech_t',
             'dlc_scania_s_2024e', 'dlc_volvo_fh_2021', 'dlc_volvo_fh_2024'}

def q(v):
    if v is None: return 'NULL'
    if isinstance(v, bool): return '1' if v else '0'
    if isinstance(v, (int, float)): return str(v)
    s = str(v).replace('\\', '\\\\').replace("'", "''").replace('\n', ' ')
    return "'" + s + "'"
def dlc(a): return MANIFEST_ID.get(a) if a else None

def inserts(table, cols, rows, chunk=400):
    for i in range(0, len(rows), chunk):
        out.write('INSERT INTO %s (%s) VALUES\n' % (table, ', '.join(cols)))
        out.write(',\n'.join('(' + ', '.join(q(v) for v in r) + ')' for r in rows[i:i+chunk]))
        out.write(';\n')

def short(model_code, file):
    # /def/vehicle/truck/scania.r_2016/engine/dc16_770.sii -> engine/dc16_770
    m = re.match(r'/def/vehicle/(?:truck|trailer_owned)/[^/]+/(.+)\.sii$', file)
    if m: return m.group(1)
    m = re.match(r'/def/vehicle/(.+)\.sii$', file)
    return 'wheel/' + m.group(1)

out.write('-- Catálogo de vehículos generado desde los ficheros del juego (tools/vehicles). No editar a mano:\n')
out.write('-- para actualizarlo, se vuelve a generar en una migración nueva.\n\n')

inserts('vehicle_dlcs', ['code', 'name', 'kind'], sorted(
    [(MANIFEST_ID[a], n, 'truck' if a in TRUCK_DLC else DLC_KIND.get(a, 'trailer')) for a, n in cat['dlcs'].items()]
    + [('eut2_coaches', 'Coaches', 'bus')]))

# --- modelos y piezas
part_rows = []; model_rows = []; config_rows = []
specs_keys = ('hp', 'torque_nm', 'volume_l', 'kerb_kg', 'fuel_l', 'gears', 'retarder', 'trailer_mass_kg')
def add_parts(model_code, kind, parts):
    seen = {}
    for p in parts:
        code = short(model_code, p['file'])
        slot = p['slot']
        name_es, name_en = p['name_es'] or code, p['name_en'] or code
        if slot == 'paint_job':
            # variantes _a/_b/_c (tamaños de cabina) de la misma pintura: una sola entrada
            base = re.sub(r'_[abc]$', '', code)
            if base in seen:
                if seen[base] == p['price']: continue
            else:
                seen[base] = p['price']; code = base
        specs = {k: p[k] for k in specs_keys if p.get(k) not in (None, 0)}
        if p.get('info_es'): specs['info'] = p['info_es']; specs['info_en'] = p['info_en']
        suit = None
        if p.get('suitable_for') and slot != 'paint_job':
            suit = ','.join(s.split('.')[0] for s in p['suitable_for'])[:1000]
        part_rows.append((model_code, kind, slot, code[:100], p['unit'].split('.')[0][:60], name_es[:120], name_en[:120], int(p['price'] or 0) * 100,
                          int(p['unlock'] or 0), p['part_type'] or 'factory', dlc(p['dlc']),
                          json.dumps(specs, ensure_ascii=False) if specs else None, suit))

dealer_by_model = {}
for d in cat['truck_dealer'] + cat['trailer_dealer']:
    dealer_by_model.setdefault(d['model'], []).append(d)

sort = 0
for t in cat['trucks']:
    code = t['code']; brand = code.split('.')[0]; sort += 1
    configs = dealer_by_model.get(code, [])
    sold_new = bool(configs) or code in ELECTRIC
    model_rows.append((code, 'truck', BRANDS[brand], BRANDS[brand] + ' ' + TRUCKS[code], BRANDS_EN[brand] + ' ' + TRUCKS[code],
                       code.replace('.', '-').replace('_', '-'), dlc(t['dlc']), sold_new, code in ELECTRIC, sort))
    add_parts(code, 'truck', t['parts'])
for t in cat['trailers']:
    code = t['code']; brand = code.split('.')[0]; sort += 1
    es, en = TRAILERS[code]
    name_es = (BRANDS[brand] + ' ' + es) if brand != 'scs' else 'Semirremolque ' + es[0].lower() + es[1:]
    name_en = (BRANDS_EN[brand] + ' ' + en) if brand != 'scs' else en + ' semi-trailer'
    model_rows.append((code, 'trailer', BRANDS[brand], name_es, name_en, code.replace('.', '-').replace('_', '-'),
                       dlc(t['dlc']), True, False, sort))
    add_parts(code, 'trailer', t['parts'])
add_parts('_truck', 'truck', cat['truck_wheels'])
add_parts('_trailer', 'trailer', cat['trailer_wheels'])

# Autobuses del DLC Coaches (12-11-2026). No está instalado en el PC de referencia: catálogo pendiente de extraer.
for i, (code, brand, name) in enumerate([('man.lions_coach', 'MAN', "MAN Lion's Coach"), ('scania.touring', 'Scania', 'Scania Touring'),
                                         ('volvo.9700dd', 'Volvo', 'Volvo 9700 DD')]):
    model_rows.append((code, 'bus', brand, name, name, code.replace('.', '-').replace('_', '-'), 'eut2_coaches', False, False, 900 + i))

inserts('vehicle_models', ['code', 'kind', 'brand', 'name', 'name_en', 'slug', 'dlc', 'sold_new', 'electric', 'sort'], model_rows)
inserts('vehicle_parts', ['model_code', 'kind', 'slot', 'code', 'unit', 'name', 'name_en', 'price_cents', 'unlock_level', 'part_type',
                          'dlc', 'specs', 'suitable_for'], part_rows, 300)

# --- configuraciones de concesionario (vehículo nuevo). Los modelos sin ellas reciben una "básica" con las piezas por defecto.
def cfg_name(d):
    return d['name'].replace('_', ' ').upper()
for d in cat['truck_dealer'] + cat['trailer_dealer']:
    parts = [short(d['model'], p) for p in d['parts'] if not p.endswith('/data.sii')]
    parts = [re.sub(r'(paint_job/[^/]+?)_[abc]$', r'\1', p) for p in parts]
    config_rows.append((d['model'], d['name'], cfg_name(d), cfg_name(d), dlc(d['dlc']), d['price'] * 100, json.dumps(parts)))
# Configuración básica para modelos sin configuraciones de concesionario (descatalogados y eléctricos):
# la pieza más barata de cada hueco principal, compatible con el chasis y la cabina elegidos.
have = {d['model'] for d in cat['truck_dealer'] + cat['trailer_dealer']}
for t in cat['trucks']:
    if t['code'] in have: continue
    chosen = {}; names = set(); total = 0
    for slot in ('chassis', 'cabin', 'interior', 'engine', 'transmission', 'head_light', 'paint_job'):
        cands = [p for p in t['parts'] if p['slot'] == slot]
        ok = [p for p in cands if not p.get('suitable_for') or any(x.split('.')[0] in names for x in p['suitable_for'])]
        if not ok: ok = cands
        if not ok: continue
        best = min(ok, key=lambda p: (p['price'], p['file']))
        chosen[slot] = short(t['code'], best['file']); names.add(best['unit'].split('.')[0]); total += best['price']
    if slot == 'paint_job' and 'paint_job' in chosen:
        chosen['paint_job'] = re.sub(r'_[abc]$', '', chosen['paint_job'])
    config_rows.append((t['code'], t['code'].replace('.', '_') + '_base', 'BÁSICO', 'BASIC', dlc(t['dlc']), total * 100,
                        json.dumps(list(chosen.values()))))
inserts('vehicle_configs', ['model_code', 'code', 'name', 'name_en', 'dlc', 'price_cents', 'parts'], config_rows, 100)
out.close()
print('modelos', len(model_rows), 'piezas', len(part_rows), 'configs', len(config_rows))
