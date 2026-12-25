// Red de carreteras aproximada: une cada ciudad con sus vecinas más cercanas si el tramo va por tierra.
// Es una representación hasta importar la red real del juego.
import fs from 'fs';
import { feature } from 'topojson-client';
import { geoContains, geoDistance, geoInterpolate } from 'd3-geo';
const topo = JSON.parse(fs.readFileSync('node_modules/world-atlas/countries-50m.json'));
const land = feature(topo, topo.objects.land);
const rows = fs.readFileSync('cities.tsv', 'utf8').split('\n').filter(l => l && !l.startsWith('#')).map(l => l.split('|'));
const pts = rows.map(r => ({ code: r[0], p: [parseFloat(r[6]), parseFloat(r[5])] }));
const R = 6371, K = 3, MAXKM = 320;
const onLand = (a, b) => { const f = geoInterpolate(a, b); for (let i = 1; i < 12; i++) if (!geoContains(land, f(i / 12))) return false; return true; };
const edges = new Map();
for (const a of pts) {
  const near = pts.filter(b => b !== a).map(b => ({ b, d: geoDistance(a.p, b.p) * R })).sort((x, y) => x.d - y.d);
  let n = 0;
  for (const { b, d } of near) {
    if (n >= K || d > MAXKM) break;
    // Gabriel: descarta el tramo si otra ciudad queda "en medio" (evita líneas paralelas redundantes)
    const mid = geoInterpolate(a.p, b.p)(0.5);
    if (pts.some(c => c !== a && c !== b && geoDistance(mid, c.p) * R < d / 2 * 0.92)) continue;
    if (!onLand(a.p, b.p)) continue;
    edges.set([a.code, b.code].sort().join('-'), [a, b]); n++;
  }
}
export default [...edges.values()].map(([a, b]) => [a.p, b.p]);

/** Los mismos tramos por código de ciudad, más el enlace más corto entre las zonas que quedan sueltas (ferris y puentes). */
export function graph() {
  const links = [...edges.values()].map(([a, b]) => [a.code, b.code]);
  const group = new Map(pts.map((p) => [p.code, p.code]));
  const root = (c) => { while (group.get(c) !== c) c = group.get(c); return c; };
  for (const [a, b] of links) group.set(root(a), root(b));
  const pairs = [];
  pts.forEach((a, i) => pts.slice(i + 1).forEach((b) => pairs.push([geoDistance(a.p, b.p), a.code, b.code])));
  for (const [, a, b] of pairs.sort((x, y) => x[0] - y[0])) {
    if (root(a) === root(b)) continue;
    group.set(root(a), root(b));
    links.push([a, b]);
  }
  return links;
}
console.error('tramos', edges.size);
