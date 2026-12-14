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
})();
