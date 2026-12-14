import fs from 'fs';
import { feature, mesh } from 'topojson-client';
import { geoMercator, geoPath } from 'd3-geo';
import roads from './roads.mjs';
const topo = JSON.parse(fs.readFileSync('node_modules/world-atlas/countries-50m.json'));
const W = 1400, H = 900;
// Margen a izquierda y derecha para que el mapa llene pantallas anchas (se ve más allá de Europa).
const PAD = 1000, WW = W + 2 * PAD;
const bounds = { type: 'MultiPoint', coordinates: [[-25, 34], [40, 34], [40, 71.8], [-25, 71.8], [7.5, 34], [7.5, 71.8]] };
const fitted = geoMercator().fitSize([W, H], bounds);
const [tx, ty] = fitted.translate();
// misma escala y origen que el mapa de 1400 x 900 (las ciudades no se mueven); el lienzo empieza en x = -PAD
const proj = geoMercator().scale(fitted.scale()).translate([tx + PAD, ty]).clipExtent([[0, 0], [WW, H]]);
const path = geoPath(proj).digits(0);
const land = feature(topo, topo.objects.land);
const borders = mesh(topo, topo.objects.countries, (a, b) => a !== b);
const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${WW} ${H}"><rect width="${WW}" height="${H}" fill="#0c171c"/><path fill="#14262e" d="${path(land)}"/><path fill="none" stroke="#23404b" stroke-width="0.8" stroke-linejoin="round" d="${path(borders)}"/><path fill="none" stroke="#29495a" stroke-width="0.9" stroke-linecap="round" d="${path({ type: 'MultiLineString', coordinates: roads })}"/></svg>`;
fs.writeFileSync('europe.svg', svg);
console.log(JSON.stringify({ W, H, PAD, scale: proj.scale(), tx, ty }));
console.log(fitted([-0.3763, 39.4699]));
