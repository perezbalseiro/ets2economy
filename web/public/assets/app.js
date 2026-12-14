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

    // Confirmaciones
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (e) => {
            if (!window.confirm(el.dataset.confirm)) e.preventDefault();
        });
    });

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

    // Catálogo de vehículos: pestañas Camiones / Remolques / Autobuses (sin JS se ven las tres seguidas)
    const kindTabs = document.querySelector('[data-kind-tabs]');
    if (kindTabs) {
        const tabs = kindTabs.querySelectorAll('[data-kind]');
        const pick = (k) => {
            tabs.forEach((t) => t.toggleAttribute('aria-current', t.dataset.kind === k));
            document.querySelectorAll('[data-kind-panel]').forEach((p) => { p.hidden = p.dataset.kindPanel !== k; });
        };
        tabs.forEach((t) => t.addEventListener('click', (e) => { e.preventDefault(); pick(t.dataset.kind); history.replaceState(null, '', t.hash); }));
        const fromHash = [...tabs].find((t) => t.hash === location.hash);
        pick((fromHash || tabs[0]).dataset.kind);
    }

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
        const open = (id) => {
            const d = data[id]; if (!d || !panel) return;
            panel.querySelectorAll('[data-f]').forEach((el) => { el.textContent = d[el.dataset.f] ?? ''; });
            panel.querySelectorAll('[data-href]').forEach((el) => { el.href = d[el.dataset.href]; });
            panel.querySelector('[data-progress]').style.width = (d.progress || 0) + '%';
            root.querySelectorAll('.on').forEach((el) => el.classList.remove('on'));
            root.querySelectorAll(`[data-job="${id}"]`).forEach((el) => el.classList.add('on'));
            panel.hidden = false; root.setAttribute('data-panel', '');
        };
        root.querySelectorAll('.truck').forEach((t) => {
            t.addEventListener('click', () => open(t.dataset.job));
            t.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(t.dataset.job); } });
        });
        root.querySelectorAll('[data-open-job]').forEach((b) => b.addEventListener('click', () => open(b.dataset.openJob)));
        panel && panel.querySelector('[data-close]').addEventListener('click', () => { panel.hidden = true; root.removeAttribute('data-panel'); root.querySelectorAll('.on').forEach((el) => el.classList.remove('on')); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && panel) { panel.hidden = true; root.removeAttribute('data-panel'); } });
    }

    // Cerrar el menú de perfil al hacer clic fuera
    document.addEventListener('click', (e) => {
        document.querySelectorAll('details.me[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });
})();
