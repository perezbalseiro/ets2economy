// ETS2 Economy: mejoras progresivas. Toda la web funciona sin JavaScript.
(() => {
    'use strict';

    // Menú móvil
    const btn = document.querySelector('.menu-btn');
    const nav = document.getElementById('nav');
    if (btn && nav) {
        btn.addEventListener('click', () => {
            const open = nav.classList.toggle('open');
            btn.setAttribute('aria-expanded', String(open));
        });
    }

    // Filtro de listas (ciudades)
    document.querySelectorAll('[data-filter]').forEach((input) => {
        const root = document.querySelector(input.dataset.filter);
        if (!root) return;
        const norm = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        input.addEventListener('input', () => {
            const q = norm(input.value.trim());
            root.querySelectorAll('[data-filter-group]').forEach((group) => {
                let any = false;
                group.querySelectorAll('[data-filter-item]').forEach((item) => {
                    const hit = !q || norm(item.dataset.filterItem).includes(q);
                    item.hidden = !hit;
                    any = any || hit;
                });
                group.hidden = !any;
            });
        });
    });

    // Menú lateral en el móvil: es una tira que se desliza; se coloca en la página actual
    const here = document.querySelector('.side__nav [aria-current]');
    if (here) here.parentElement.scrollLeft = here.offsetLeft - here.parentElement.offsetLeft - 16;

    // Las pestañas que no caben se deslizan: se deja a la vista la que está abierta
    document.querySelectorAll('.tabs [aria-current]').forEach((tab) => {
        tab.parentElement.scrollLeft = tab.offsetLeft - tab.parentElement.offsetLeft - 16;
    });

    // Confirmaciones
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (e) => {
            if (!window.confirm(el.dataset.confirm)) e.preventDefault();
        });
    });

    // Gráficos: el dato exacto al pasar por encima o tocar
    const marks = document.querySelectorAll('[data-tip]');
    if (marks.length) {
        const tip = document.createElement('div');
        tip.className = 'bk-tip';
        tip.hidden = true;
        document.body.append(tip);
        const show = (e) => {
            tip.textContent = e.currentTarget.dataset.tip;
            tip.hidden = false;
            tip.style.left = `${Math.max(8, Math.min(e.clientX + 12, window.innerWidth - tip.offsetWidth - 8))}px`;
            tip.style.top = `${Math.max(8, e.clientY - tip.offsetHeight - 12)}px`;
        };
        marks.forEach((el) => {
            el.addEventListener('pointermove', show);
            el.addEventListener('pointerdown', show);
            el.addEventListener('pointerleave', () => { tip.hidden = true; });
        });
    }

    // Copiar token al portapapeles
    document.querySelectorAll('[data-copy]').forEach((el) => {
        el.addEventListener('click', () => navigator.clipboard && navigator.clipboard.writeText(el.textContent.trim()));
    });

    // Presupuesto de viaje en vivo (mismas fórmulas que Domain\Travel::quote)
    const form = document.querySelector('[data-travel]');
    if (form) {
        const cfg = JSON.parse(form.dataset.travel);
        const money = new Intl.NumberFormat(cfg.lang === 'es' ? 'es-ES' : 'en-GB', { style: 'currency', currency: 'EUR' });
        const select = form.querySelector('select[name=to]');
        const dur = (min) => { const h = Math.floor(min / 60), m = min % 60; return h ? `${h} h ${String(m).padStart(2, '0')} min` : `${m} min`; };
        const update = () => {
            const opt = select.selectedOptions[0];
            const km = opt && opt.dataset.km ? parseInt(opt.dataset.km, 10) : null;
            Object.entries(cfg.modes).forEach(([mode, r]) => {
                const label = form.querySelector(`[data-quote="${mode}"]`);
                const radio = form.querySelector(`input[name=mode][value="${mode}"]`);
                if (km === null) {
                    label.textContent = `${money.format(r.fixed / 100)} + ${money.format(r.per_km / 100)}/km`;
                    radio.disabled = false;
                    return;
                }
                const cost = r.fixed + r.per_km * km;
                const time = r.overhead + Math.ceil(km / r.kmh * 60);
                const ok = km >= r.min_km;
                radio.disabled = !ok;
                if (!ok && radio.checked) form.querySelector('input[name=mode][value=train]').checked = true;
                label.textContent = ok ? `${money.format(cost / 100)} · ${dur(time)}` : '—';
                label.classList.toggle('neg', ok && cost > cfg.cash);
            });
        };
        select.addEventListener('change', update);
        update();
    }

    // Pestañas que cambian de bloque sin salir de la página (partials/tabs.php); sin JS se ven todos los bloques seguidos
    document.querySelectorAll('[data-tabs]').forEach((nav) => {
        const tabs = [...nav.querySelectorAll('a')], panel = (t) => document.getElementById(t.hash.slice(1));
        const pick = (on) => tabs.forEach((t) => {
            if (t === on) t.setAttribute('aria-current', 'true'); else t.removeAttribute('aria-current');
            panel(t).toggleAttribute('data-on', t === on);
        });
        // la dirección puede llevar a un bloque de unas pestañas que están dentro de otras
        const fromHash = () => { const to = document.getElementById(location.hash.slice(1)), t = to && tabs.find((x) => panel(x).contains(to)); if (t) pick(t); };
        tabs.forEach((t) => t.addEventListener('click', (e) => { e.preventDefault(); pick(t); history.replaceState(null, '', t.hash); }));
        fromHash(); window.addEventListener('hashchange', fromHash);
    });

    // Catálogo de vehículos: un desplegable por marca muestra solo los modelos de esa marca
    document.querySelectorAll('[data-catalog]').forEach((sec) => {
        const sel = sec.querySelector('[data-brand-select]');
        if (!sel) return;
        const show = () => {
            sec.toggleAttribute('data-all', sel.value === 'all');
            sec.querySelectorAll('[data-brand]').forEach((b) => b.toggleAttribute('data-shown', sel.value === 'all' || b.dataset.brand === sel.value));
        };
        sec.setAttribute('data-js', ''); sel.addEventListener('change', show); show();
    });

    // Mapa: zoom y desplazamiento cambiando el viewBox, y panel lateral del porte
    const svg = document.querySelector('[data-map]');
    if (svg) {
        const root = svg.closest('.map');
        const W = svg.viewBox.baseVal.width, H = svg.viewBox.baseVal.height, PAD = Number(svg.dataset.pad || 0);
        // El viewBox sigue la proporción de la pantalla; al alejar se puede ver el mapa entero con margen alrededor.
        let roads = svg.querySelector('[data-roads]');
        const ratio = () => { const r = svg.getBoundingClientRect(); return r.height / Math.max(1, r.width); };
        // en horizontal el fondo llega de -PAD a W + PAD, así que en pantallas anchas se llena de lado a lado
        const maxW = () => Math.min(W + 2 * PAD, Math.max(W, H / ratio()) * 1.08);
        let vb = { x: 0, y: 0, w: W, h: H };
        const apply = () => {
            vb.w = Math.min(maxW(), Math.max(W / 8, vb.w)); vb.h = vb.w * ratio();
            vb.x = Math.min(W + PAD - vb.w, Math.max(-PAD, vb.x));
            vb.y = vb.h >= H ? Math.min(0, Math.max(H - vb.h, vb.y)) : Math.min(H - vb.h, Math.max(0, vb.y));
            svg.setAttribute('viewBox', `${vb.x} ${vb.y} ${vb.w} ${vb.h}`);
            root.toggleAttribute('data-zoomed', vb.w < W / 2.2);
            // al acercarse, carreteras con todo el detalle; se cambian cuando ya han llegado para que no parpadee
            if (roads && vb.w < W / 2.2) {
                const url = roads.dataset.roads, img = new Image();
                img.onload = () => target.setAttribute('href', url); img.src = url;
                const target = roads; roads = null;
            }
            // --k = unidades del SVG por píxel de pantalla: puntos y textos mantienen su tamaño en cualquier pantalla y zoom
            root.style.setProperty('--k', String(vb.w / Math.max(1, svg.getBoundingClientRect().width)));
        };
        // al cargar, encuadre con todas las ciudades del juego a la vista
        const fit = () => { const g = svg.querySelector('.map__cities'); const bb = g && g.getBBox();
            if (!bb || !bb.width) { vb = { x: 300, y: 290, w: 960 }; apply(); return; }
            const pad = 0.04, w = Math.max(bb.width, bb.height / ratio()) * (1 + 2 * pad);
            vb = { x: bb.x + bb.width / 2 - w / 2, y: bb.y + bb.height / 2 - w * ratio() / 2, w }; apply(); };
        fit();
        window.addEventListener('resize', () => { const cx = vb.x + vb.w / 2, cy = vb.y + vb.h / 2; apply(); vb.x = cx - vb.w / 2; vb.y = cy - vb.h / 2; apply(); });
        const toSvg = (cx, cy) => { const r = svg.getBoundingClientRect(); const s = Math.max(r.width / vb.w, r.height / vb.h);
            const ox = (r.width - vb.w * s) / 2, oy = (r.height - vb.h * s) / 2; return { x: vb.x + (cx - r.left - ox) / s, y: vb.y + (cy - r.top - oy) / s, s }; };
        const zoom = (f, cx, cy) => { const r = svg.getBoundingClientRect(); const p = toSvg(cx ?? r.left + r.width / 2, cy ?? r.top + r.height / 2);
            const nw = Math.min(maxW(), Math.max(W / 8, vb.w * f)); const k = nw / vb.w;
            vb = { x: p.x - (p.x - vb.x) * k, y: p.y - (p.y - vb.y) * k, w: nw }; apply(); };
        svg.addEventListener('wheel', (e) => { e.preventDefault(); zoom(e.deltaY > 0 ? 1.2 : 1 / 1.2, e.clientX, e.clientY); }, { passive: false });
        root.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => zoom(b.dataset.zoom === '1' ? 1 / 1.4 : 1.4)));
        let drag = null;
        svg.addEventListener('pointerdown', (e) => { if (e.target.closest('.truck, .city')) return; drag = { x: e.clientX, y: e.clientY, vx: vb.x, vy: vb.y, s: toSvg(0, 0).s }; svg.setPointerCapture(e.pointerId); svg.classList.add('dragging'); });
        svg.addEventListener('pointermove', (e) => { if (!drag) return; vb.x = drag.vx - (e.clientX - drag.x) / drag.s; vb.y = drag.vy - (e.clientY - drag.y) / drag.s; apply(); });
        const end = () => { drag = null; svg.classList.remove('dragging'); };
        svg.addEventListener('pointerup', end); svg.addEventListener('pointercancel', end);

        // Ficha flotante de la ciudad: nombre, garajes ocupados y empresas
        const tip = root.querySelector('[data-tip-box]');
        const showTip = (c, x, y) => {
            tip.querySelector('strong').textContent = c.dataset.tip; tip.querySelector('span').textContent = c.dataset.tipSub;
            const r = root.getBoundingClientRect(); tip.hidden = false;
            tip.style.left = Math.min(x - r.left + 14, r.width - tip.offsetWidth - 8) + 'px'; tip.style.top = Math.max(8, y - r.top - tip.offsetHeight - 10) + 'px';
        };
        root.querySelectorAll('.city[data-tip]').forEach((c) => {
            c.addEventListener('pointerenter', (e) => showTip(c, e.clientX, e.clientY));
            c.addEventListener('pointermove', (e) => showTip(c, e.clientX, e.clientY));
            c.addEventListener('pointerleave', () => { tip.hidden = true; });
            c.addEventListener('focus', () => { const b = c.getBoundingClientRect(); showTip(c, b.right, b.top); });
            c.addEventListener('blur', () => { tip.hidden = true; });
        });

        const data = JSON.parse((document.getElementById('map-jobs') || {}).textContent || '{}');
        const panel = root.querySelector('[data-map-panel]');
        let shown = null;
        const open = (id) => {
            const d = data[id]; if (!d || !panel) return;
            panel.querySelectorAll('[data-f]').forEach((el) => {
                el.textContent = d[el.dataset.f] ?? '';
                const tile = el.closest('.tile'); if (tile) tile.hidden = !el.textContent; // lo que no se sabe no se enseña
            });
            panel.querySelectorAll('[data-href]').forEach((el) => { el.href = d[el.dataset.href] || '#'; });
            panel.querySelectorAll('[data-trip]').forEach((el) => { el.hidden = !d.to; });
            panel.querySelector('[data-progress]').style.width = (d.progress || 0) + '%';
            root.querySelectorAll('.on').forEach((el) => el.classList.remove('on'));
            root.querySelectorAll(`[data-job="${id}"]`).forEach((el) => el.classList.add('on'));
            panel.hidden = false; root.setAttribute('data-panel', ''); shown = id;
        };
        root.querySelectorAll('.truck').forEach((t) => {
            t.addEventListener('click', () => open(t.dataset.job));
            t.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(t.dataset.job); } });
        });
        root.querySelectorAll('[data-open-job]').forEach((b) => b.addEventListener('click', () => open(b.dataset.openJob)));
        const close = () => { shown = null; panel.hidden = true; root.removeAttribute('data-panel'); root.querySelectorAll('.on').forEach((el) => el.classList.remove('on')); };
        panel && panel.querySelector('[data-close]').addEventListener('click', close);
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && panel) close(); });

        // Camiones en directo: al pulsar uno se abre su ficha, que se actualiza sola
        const list = root.querySelector('[data-live-list]');
        svg.addEventListener('live', (e) => {
            Object.keys(data).filter((id) => id.startsWith('live-')).forEach((id) => delete data[id]);
            list.replaceChildren(...e.detail.map((t) => {
                const id = `live-${t.id}`;
                data[id] = t;
                const li = document.createElement('li'), b = document.createElement('button'), s = document.createElement('span');
                b.type = 'button'; b.className = 'link'; b.textContent = t.driver; b.addEventListener('click', () => open(id));
                s.className = 'muted small'; s.textContent = [t.to ? `${t.from} → ${t.to}` : '', t.status].filter(Boolean).join(' · ');
                li.append(b, s);
                return li;
            }));
            const empty = root.querySelector('[data-live-empty]'); if (empty) empty.hidden = e.detail.length > 0;
            const wanted = location.hash.slice(1); // desde la portada se llega con #live-<jugador>
            if (shown && shown.startsWith('live-')) { if (data[shown]) open(shown); else close(); }
            else if (!shown && data[wanted]) { open(wanted); history.replaceState(null, '', location.pathname); }
        });
        svg.addEventListener('live-open', (e) => open(`live-${e.detail}`));
    }

    // Camiones en directo, en el mapa y en la portada: pide las posiciones cada 10 s y desliza cada camión hasta la nueva
    document.querySelectorAll('svg[data-live]').forEach((map) => {
        const EVERY = 10000;
        const scope = map.closest('section'), link = map.dataset.liveLink;
        const routes = map.querySelector('[data-live-routes]'), layer = map.querySelector('[data-live-trucks]');
        const trucks = new Map();
        const make = (tag, cls, attrs = {}) => {
            const n = document.createElementNS('http://www.w3.org/2000/svg', tag);
            if (cls) n.setAttribute('class', cls);
            Object.entries(attrs).forEach(([k, v]) => n.setAttribute(k, v));
            return n;
        };
        if (link) {
            // El mapa grande calcula --k al hacer zoom; aquí solo cambia con el tamaño de la ventana
            const scale = () => { const r = map.getBoundingClientRect(), v = map.viewBox.baseVal; map.style.setProperty('--k', String(1 / Math.max(r.width / v.width, r.height / v.height))); };
            scale(); window.addEventListener('resize', scale);
        }
        const add = (t) => {
            const g = make(link ? 'a' : 'g', 'truck truck--live', link ? { href: `${link}#live-${t.id}` } : { tabindex: '0', role: 'button', 'data-job': `live-${t.id}` });
            const icon = make('g', 'truck__icon'), name = make('text', 'truck__name');
            name.style.transform = 'translateY(calc(-16px * var(--k)))';
            icon.append(make('circle', 'truck__halo', { r: 11 }), make('path', '', { d: 'M-7.5,-4.5 h9 v7 h-9 z M2.5,-2.5 h2.6 l2.4,2.6 v2.4 h-5 z' }),
                make('circle', '', { cx: -4.5, cy: 4, r: 1.6 }), make('circle', '', { cx: 4.5, cy: 4, r: 1.6 }));
            g.append(icon, name);
            if (!link) {
                const tell = () => map.dispatchEvent(new CustomEvent('live-open', { detail: t.id }));
                g.addEventListener('click', tell);
                g.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); tell(); } });
            }
            layer.append(g);
            return g;
        };
        const draw = (list) => {
            const seen = new Set(list.map((t) => t.id));
            trucks.forEach((g, id) => { if (!seen.has(id)) { g.remove(); trucks.delete(id); } });
            const on = new Set([...routes.querySelectorAll('.on')].map((g) => g.dataset.job));
            routes.replaceChildren();
            list.forEach((t) => {
                if (!trucks.has(t.id)) trucks.set(t.id, add(t));
                const g = trucks.get(t.id);
                g.style.transform = `translate(${t.x}px, ${t.y}px)`;
                g.classList.toggle('truck--off', !t.online);
                g.setAttribute('aria-label', t.to ? `${t.driver}: ${t.from} → ${t.to}` : t.driver);
                g.querySelector('text').textContent = t.driver;
                if (!t.route.length) return;
                const id = `live-${t.id}`, trip = make('g', `live-trip${t.online ? '' : ' off'}${on.has(id) ? ' on' : ''}`, { 'data-job': id });
                const end = t.route[t.route.length - 1];
                trip.append(make('polyline', 'live-route', { points: t.route.join(' ') }),
                    make('polyline', 'live-trail', { points: [...t.trail, [t.x, t.y]].join(' ') }), make('circle', 'live-end', { cx: end[0], cy: end[1] }));
                routes.append(trip);
            });
            const badge = scope.querySelector('[data-live-badge]'), n = list.filter((t) => t.online).length;
            scope.querySelector('[data-live-count]').textContent = String(n);
            if (badge) badge.hidden = n === 0;
            map.dispatchEvent(new CustomEvent('live', { detail: list }));
        };
        const load = async () => {
            if (document.hidden) return;
            try {
                const r = await fetch(map.dataset.live, { cache: 'no-store' });
                if (r.ok) draw((await r.json()).trucks);
            } catch { /* sin conexión: se reintenta en la siguiente vuelta */ }
        };
        load();
        setInterval(load, EVERY);
        document.addEventListener('visibilitychange', load);
    });

    // Cerrar el menú de perfil al hacer clic fuera
    document.addEventListener('click', (e) => {
        document.querySelectorAll('details.me[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });
})();
