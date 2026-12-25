// Genera web/src/Domain/data/roads.php: los tramos de la red aproximada, para trazar rutas entre ciudades.
import fs from 'fs';
import { graph } from './roads.mjs';
const links = graph();
fs.writeFileSync('../../web/src/Domain/data/roads.php', `<?php
// Generado por tools/mapgen/graph.mjs. No editar a mano. Tramos entre ciudades (cities.code)
return [
${links.map(([a, b]) => `['${a}','${b}'],`).join('\n')}
];
`);
console.log('tramos con enlaces', links.length);
