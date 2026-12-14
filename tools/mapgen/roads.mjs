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
    edges.set([a.code, b.code].sort().join('-'), [a.p, b.p]); n++;
  }
}
export default [...edges.values()];
console.error('tramos', edges.size);
