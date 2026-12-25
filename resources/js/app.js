import './bootstrap';

const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const ease = 'cubic-bezier(0.22, 1, 0.36, 1)';
let lastUse = 0;
['pointerdown', 'keydown'].forEach((e) => addEventListener(e, () => { lastUse = performance.now(); }, { capture: true, passive: true }));

/* ---------- tabs: the mark slides, the content under them comes in softly ---------- */
const chosen = (tabs) => tabs.querySelector('button:is([aria-selected="true"], [aria-pressed="true"])');
function ink(tabs, move = true) {
    const on = chosen(tabs);
    tabs.classList.toggle('inked', !!on);
    if (!on || !on.offsetWidth) return;
    tabs.style.setProperty('--x', `${on.offsetLeft}px`);
    tabs.style.setProperty('--w', `${on.offsetWidth}px`);
    if (tabs.scrollWidth > tabs.clientWidth) tabs.scrollTo({ left: on.offsetLeft - 40, behavior: move && !calm ? 'smooth' : 'auto' });
}
function follow(tabs) {
    if (tabs._on !== undefined) return;
    tabs._on = chosen(tabs);
    ink(tabs, false);
    new ResizeObserver(() => ink(tabs, false)).observe(tabs);
    new MutationObserver(() => {
        const now = chosen(tabs);
        const label = now?.textContent.replace(/[\d,\s]+$/, '');
        ink(tabs);
        if (now === tabs._on) return;
        tabs._on = now;
        if (calm || !label) return;
        let n = 0;
        for (let el = tabs.nextElementSibling; el; el = el.nextElementSibling) {
            el.animate([{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 360, delay: Math.min(n++, 6) * 35, easing: ease, fill: 'backwards' });
        }
    }).observe(tabs, { subtree: true, childList: true, attributes: true, attributeFilter: ['aria-selected', 'aria-pressed'] });
}
const look = () => document.querySelectorAll('.tabs:has(button)').forEach(follow);

/* ---------- a question of our own instead of the browser's box ---------- */
let box;
function ask(message, button) {
    if (!box) {
        box = document.createElement('dialog');
        box.className = 'ask';
        box.innerHTML = '<p id="ask-text"></p><div><button type="button" class="btn" value="">Cancel</button><button type="button" class="btn primary" value="yes"></button></div>';
        box.setAttribute('aria-labelledby', 'ask-text');
        box.addEventListener('click', (e) => { if (e.target === box) box.close(''); else if (e.target.matches('button')) box.close(e.target.value); });
        document.body.append(box);
    }
    const [no, yes] = box.querySelectorAll('button');
    const danger = button.matches('.danger, .neg');
    box.querySelector('p').textContent = message;
    yes.textContent = button.textContent.trim() || 'Yes';
    yes.classList.toggle('danger', danger);
    box.returnValue = '';
    box.showModal();
    (danger ? no : yes).focus();
    return new Promise((done) => box.addEventListener('close', () => done(box.returnValue === 'yes'), { once: true }));
}

document.addEventListener('livewire:init', () => {
    const { Livewire } = window;

    // Runs after Livewire's own "confirm" on the same element and takes its place.
    Livewire.hook('directive.init', ({ el, directive }) => {
        if (directive.value !== 'confirm' || directive.modifiers.includes('prompt')) return;
        const message = directive.expression.replaceAll('\\n', '\n') || 'Are you sure?';
        queueMicrotask(() => { el.__livewire_confirm = (go, stop) => { ask(message, el).then((yes) => (yes ? go() : stop())); }; });
    });

    // Signed out, or in another company since: show the page as it is now instead of an error window.
    Livewire.hook('request', ({ fail }) => fail(({ status, preventDefault }) => {
        if (![401, 409, 419].includes(status)) return;
        preventDefault();
        location.reload();
    }));

    // The server does not know where the mark stands; keep it through an update.
    Livewire.hook('morph.updating', ({ el, toEl }) => {
        if (!el.classList?.contains('inked')) return;
        toEl.classList.add('inked');
        toEl.setAttribute('style', el.getAttribute('style') ?? '');
    });

    // A thin line on top when an answer takes longer than a moment, but not for quiet polling.
    const bar = Object.assign(document.createElement('div'), { className: 'working' });
    bar.setAttribute('aria-hidden', 'true');
    document.body.append(bar);
    let open = 0;
    Livewire.hook('commit', ({ respond, fail }) => {
        if (performance.now() - lastUse > 1500) return;
        let over = false;
        open++;
        const wait = setTimeout(() => bar.classList.add('on'), 160);
        const end = () => { if (over) return; over = true; clearTimeout(wait); if (--open === 0) bar.classList.remove('on'); };
        respond(() => { end(); setTimeout(look); });
        fail(end);
    });
});

look();
// On a phone the row of screens is wider than the window: bring the open one into view.
document.querySelectorAll('nav.tabs').forEach((t) => { const on = t.querySelector('[aria-current="page"]'); if (on) t.scrollLeft = on.offsetLeft - (t.clientWidth - on.offsetWidth) / 2; });
document.fonts?.ready.then(() => document.querySelectorAll('.tabs.inked').forEach((t) => ink(t, false)));
addEventListener('load', () => setTimeout(() => document.documentElement.classList.add('ready'), 500));
