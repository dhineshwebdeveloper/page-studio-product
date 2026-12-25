const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

// The bar on top steps aside while you read down and comes back when you scroll up.
const top = document.querySelector('.top');
let last = scrollY;
addEventListener('scroll', () => {
    if (Math.abs(scrollY - last) < 8) return;
    top.classList.toggle('away', scrollY > last && scrollY > 160);
    last = scrollY;
}, { passive: true });

// The row you type, and the page that comes out of it.
const maker = document.querySelector('.maker');
if (maker) {
    const cells = Object.fromEntries([...maker.querySelectorAll('[data-cell]')].map((el) => [el.dataset.cell, el]));
    const put = Object.fromEntries([...maker.querySelectorAll('[data-put]')].map((el) => [el.dataset.put, el]));
    const picks = [...maker.querySelectorAll('[data-row]')];
    const state = maker.querySelector('.maker-state');
    const names = ['service', 'town', 'fact', 'time'];
    const slug = (s) => s.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    const value = (n) => cells[n].value.trim();
    const mark = (n) => {
        const text = value(n);
        if (put[n].textContent === text) return;
        put[n].textContent = text;
        put[n].classList.add('new');
        requestAnimationFrame(() => requestAnimationFrame(() => put[n].classList.remove('new')));
        maker.querySelector(`[data-line="${n}"]`)?.classList.toggle('gone', !text);
    };
    const finish = () => {
        put.path.textContent = `/${[slug(value('service')), slug(value('town'))].filter(Boolean).join('-in-')}/`;
        const lacks = !value('service') ? 'a service' : !value('town') ? 'a town' : !value('fact') ? `a fact about ${value('town')}` : '';
        state.dataset.state = lacks ? 'wait' : 'ok';
        put.state.textContent = lacks ? `Not written yet. The row lacks ${lacks}.` : 'Written. Waits for a person to approve it.';
    };
    let run = 0;
    const fly = (n, delay, mine) => {
        const text = value(n);
        if (!text) { mark(n); return Promise.resolve(); }
        const home = maker.getBoundingClientRect(), from = cells[n].getBoundingClientRect(), to = put[n].getBoundingClientRect();
        const chip = Object.assign(document.createElement('span'), { className: 'fly', textContent: text });
        chip.setAttribute('aria-hidden', 'true');
        chip.style.maxWidth = `${from.width + 20}px`;
        chip.style.overflow = 'hidden';
        maker.append(chip);
        const at = (r, dx = 0) => `translate(${r.left - home.left + dx}px, ${r.top - home.top}px)`;
        const move = chip.animate([
            { transform: at(from, -10), opacity: 0 },
            { transform: at(from, -10), opacity: 1, offset: 0.12 },
            { transform: at(to), opacity: 1, offset: 0.9 },
            { transform: at(to), opacity: 0 },
        ], { duration: 900, delay, easing: 'cubic-bezier(0.5, 0, 0.15, 1)', fill: 'both' });
        return new Promise((done) => {
            setTimeout(() => { if (mine === run) mark(n); }, delay + 760);
            move.finished.finally(() => { chip.remove(); done(); });
        });
    };
    const load = async (button, moving = !calm) => {
        const mine = ++run;
        maker.querySelectorAll('.fly').forEach((c) => c.remove());
        picks.forEach((b) => b.setAttribute('aria-pressed', b === button));
        button.dataset.row.split('|').forEach((v, i) => { cells[names[i]].value = v; });
        if (moving) await Promise.all(names.map((n, i) => fly(n, i * 110, mine)));
        if (mine !== run) return;
        names.forEach(mark);
        finish();
    };
    let used = calm;
    maker.addEventListener('input', () => { used = true; run++; picks.forEach((b) => b.setAttribute('aria-pressed', 'false')); names.forEach(mark); finish(); });
    maker.addEventListener('focusin', () => { used = true; });
    picks.forEach((b) => b.addEventListener('click', () => { used = true; load(b); }));

    // Until you touch it, it goes through the rows by itself while it is on the screen.
    let seen = false, turn = 0;
    if ('IntersectionObserver' in window) new IntersectionObserver(([e]) => { seen = e.isIntersecting; }, { threshold: 0.4 }).observe(maker);
    if (!calm) setInterval(() => { if (!used && seen && !document.hidden) load(picks[++turn % picks.length]); }, 5200);
}

// Parts rise once as they come in. Without script, or with reduced motion, everything is simply there.
if (!calm && 'IntersectionObserver' in window) {
    const parts = document.querySelectorAll('main section:not(.hero) :is(h2, h3, p, figure, details, table, .button)');
    const seen = new IntersectionObserver((entries) => entries.filter((e) => e.isIntersecting).forEach((e, i) => {
        e.target.style.setProperty('--wait', `${Math.min(i, 5) * 70}ms`);
        e.target.classList.add('in');
        seen.unobserve(e.target);
    }), { rootMargin: '0px 0px -8% 0px' });
    parts.forEach((el) => { if (el.getBoundingClientRect().top > innerHeight) { el.classList.add('rise'); seen.observe(el); } });
}
