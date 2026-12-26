"""Extrae de ETS2 las cargas, empresas y remolques que usa la bolsa de trabajo. Ver README.md."""
import collections
import glob
import os
import re
import sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..')
OUT = os.path.join(ROOT, 'web', 'src', 'Game', 'data', 'freight.php')
SQL = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'cargo_types.sql')

# Remolque para las cargas que no salen en los guardados porque el jugador no tenía la habilidad (ADR y pesadas):
# carrocería -> (variante, definición)
FALLBACK = {
    'chemtank': ('scs_chemt', 'scs.chemtank.single_3.paint'),
    'fueltank': ('scs_fueltank', 'scs.fueltank.single_3.fueltank'),
    'gastank': ('scs_gastank', 'scs.gastank.single_3.gastank'),
    'container': ('scs_gosck40', 'scs.gooseneck.singl_3e_40.container'),
    'curtainside': ('scs_curt', 'scs.box.single_3.curtain'),
    'refrigerated': ('scs_ref', 'scs.box.single_3.reefer'),
    'lowbed': ('scs_lowbed_3', 'scs.lowbed.single_3.short'),
    'lowboy': ('scs_lowlowd4', 'scs.lowloader.single_4_sh.short'),
}
C_MAX_KG = 11000
# céntimos por km del flete completo: valor central de cada carnet; cada carga se mueve alrededor según lo que paga en el juego
RATE = {'C': 152, 'CE': 216, 'ADR_BASIC': 320, 'ADR_TANK': 384, 'HEAVY': 512}


def units(path):
    unit = None
    for line in open(path, encoding='utf8', errors='replace'):
        m = re.match(r'^(\w+) : (\S+) \{', line)
        if m:
            unit = (m[1], m[2], {})
            yield unit
        elif unit and (m := re.match(r'^ ([\w\[\]]+): (.*)$', line)):
            unit[2][m[1]] = m[2].strip()


def fields(path):
    d = collections.defaultdict(list)
    for line in open(path, encoding='utf8', errors='replace'):
        m = re.match(r'\s*(\w+)(?:\[\])?\s*:\s*(.*)', line)
        if m:
            d[m[1]].append(m[2].split('#')[0].strip().strip('"'))
    return d


def names(path):
    return dict(re.findall(r'key\[\]:\s*"([^"]+)"\s*val\[\]:\s*"([^"]*)"', open(path, encoding='utf8').read()))


def q(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"


def main(defs, es, en, saves):
    es, en = names(es), names(en)
    out, into = collections.defaultdict(set), collections.defaultdict(set)
    for d in glob.glob(os.path.join(defs, 'company', '*', '')):
        company = os.path.basename(os.path.dirname(d))
        for kind, target in (('out', out), ('in', into)):
            for f in glob.glob(os.path.join(d, kind, '*.sii')):
                target[company].add(os.path.basename(f)[:-4])
    cities, seen = collections.defaultdict(set), collections.defaultdict(collections.Counter)
    for save in saves:
        by = {u[1]: u for u in units(save)}
        for cls, uid, attr in list(by.values()):
            if cls != 'company':
                continue
            _, _, company, city = uid.split('.')
            if city.startswith('x_'):
                continue  # lugares internos del juego, no ciudades
            cities[city].add(company)
            for k, v in attr.items():
                offer = by[v][2] if k.startswith('job_offer[') else None
                if not offer or offer['cargo'] == 'null':
                    continue
                cargo = offer['cargo'].split('.')[1]
                out[company].add(cargo)
                into[offer['target'].strip('"').split('.')[0]].add(cargo)
                td = offer['trailer_definition'].replace('trailer_def.', '')
                if re.match(r'scs\.\w+\.singl', td):
                    seen[cargo][(offer['trailer_variant'].replace('trailer.', ''), td, int(offer['units_count']))] += 1

    cargos = {}
    for path in sorted(glob.glob(os.path.join(defs, 'cargo', '*.sui'))):
        code, c = os.path.basename(path)[:-4], fields(path)
        key = c['name'][0].strip('@') if c['name'] else ''
        if key not in es or key not in en:
            continue
        mass, volume = float(c['mass'][0]), float(c['volume'][0])
        options = sorted(seen[code], key=lambda o: (-seen[code][o], o))
        if not options:
            for body in c['body_types']:
                if body not in FALLBACK:
                    continue
                variant, td = FALLBACK[body]
                t = fields(os.path.join(defs, 'vehicle', 'trailer_defs', td + '.sii'))
                payload = float(t['gross_trailer_weight_limit'][0]) - float(t['chassis_mass'][0]) - float(t['body_mass'][0])
                # el juego deja algo de margen que no conocemos: con una unidad menos de cada diez cabe siempre
                n = min(int(float(t['volume'][0]) / volume + 1e-6), int(payload / mass))
                n = max(1, int(n * 0.9)) if n > 1 else n
                if n > 0:
                    options.append((variant, td, n))
        if not options:
            continue
        # una sola cantidad por carga, para que la masa de la oferta sea la que se lleva: la más frecuente
        count = options[0][2]
        options = [o for o in options if o[2] == count][:3]
        total = round(mass * count)
        adr = int(c['adr_class'][0]) if c['adr_class'] else 0
        tank = {'chemtank', 'fueltank', 'gastank'} & set(c['body_types'])
        if adr:
            licence = 'ADR_TANK' if tank else 'ADR_BASIC'
        elif {'lowbed', 'lowboy'} & set(c['body_types']) and mass >= 8000:
            licence = 'HEAVY'
        else:
            licence = 'C' if total <= C_MAX_KG else 'CE'
        cargos[code] = dict(es=es[key], en=en[key], licence=licence, units=count, mass=total, pay=float(c['unit_reward_per_km'][0]) * count, options=options)

    for licence, rate in RATE.items():
        group = [c for c in cargos.values() if c['licence'] == licence]
        middle = sorted(c['pay'] for c in group)[len(group) // 2]
        for c in group:
            c['rate'] = round(rate * min(1.25, max(0.8, c['pay'] / middle)))
        print(licence, len(group))

    used = sorted(set().union(*cities.values()))
    lines = ['<?php', 'declare(strict_types=1);', '', '// Generado por tools/freight/build.py con los ficheros del juego. No editar a mano.', 'return [',
             "    // carga => [unidades, [[variante, definición del remolque], ...]]", "    'cargos' => ["]
    for code, c in cargos.items():
        lines.append(f"        {q(code)} => [{c['units']}, [" + ', '.join(f'[{q(v)}, {q(d)}]' for v, d, _ in c['options']) + ']],')
    lines += ['    ],', '    // empresa => [nombre (vacío si es de un DLC), cargas que envía, cargas que recibe]', "    'companies' => ["]
    for company in used:
        f = os.path.join(defs, 'company', company + '.sui')
        name = fields(f)['name'][0] if os.path.exists(f) else ''
        join = lambda s: q(' '.join(sorted(set(s) & set(cargos))))
        lines.append(f'        {q(company)} => [{q(name)}, {join(out[company])}, {join(into[company])}],')
    lines += ['    ],', '    // ciudad (código del juego) => empresas', "    'cities' => ["]
    lines += [f"        {q(city)} => {q(' '.join(sorted(cities[city])))}," for city in sorted(cities)]
    lines += ['    ],', '];', '']
    with open(OUT, 'w', encoding='utf8') as f:
        f.write('\n'.join(lines))
    with open(SQL, 'w', encoding='utf8') as f:
        f.write(',\n'.join(f" ({q(k)}, {q(c['es'])}, {q(c['en'])}, {q(c['licence'])}, {c['rate']}, {c['mass']}, {c['mass']}, 1)".replace("\\'", "''") for k, c in cargos.items()))
    print(len(cargos), 'cargas,', len(used), 'empresas,', len(cities), 'ciudades')


if __name__ == '__main__':
    if len(sys.argv) < 5:
        sys.exit(__doc__ + '\nUso: build.py <def> <es_es.sui> <en_gb.sui> <game.sii>...')
    main(sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4:])
