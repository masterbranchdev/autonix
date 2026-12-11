/**
 * Sitio público del taller: revelados al scroll, parallax/scrub ligero, navegación, detalle de servicio y
 * enlace con la agenda (Livewire). Sin librerías: IntersectionObserver + un único bucle rAF; solo transform/opacity/clip-path.
 */
const root = document.documentElement;
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
const clamp = (n, a = 0, b = 1) => Math.min(b, Math.max(a, n));

/* ───── Revelados ───── */
const reveals = document.querySelectorAll('[data-reveal], [data-mask]');
if (reduce || !('IntersectionObserver' in window)) {
    reveals.forEach((el) => el.classList.add('is-in'));
} else {
    const io = new IntersectionObserver(
        (entries) => {
            for (const e of entries) {
                if (e.isIntersecting) {
                    e.target.classList.add('is-in');
                    io.unobserve(e.target);
                }
            }
        },
        { rootMargin: '0px 0px -12% 0px', threshold: 0.08 },
    );
    // Un frame de espera: el hero se anima ya con estilos y fuentes aplicados.
    requestAnimationFrame(() => reveals.forEach((el) => io.observe(el)));
}

/* ───── Scroll: nav, progreso, scrub, dock ───── */
const nav = document.querySelector('[data-nav]');
const dock = document.querySelector('[data-dock]');
const hero = document.querySelector('[data-hero]');
const scrubs = [...document.querySelectorAll('[data-scrub]')];
const visible = new Set();
const dockHide = [...document.querySelectorAll('[data-book], #contacto')];
const dockHidden = new Set();
let ticking = false;

const update = () => {
    ticking = false;
    const y = scrollY;
    const vh = innerHeight;

    if (nav) {
        nav.classList.toggle('is-solid', y > 24);
        const max = root.scrollHeight - vh;
        nav.style.setProperty('--sp', max > 0 ? (y / max).toFixed(4) : 0);
    }

    if (!reduce) {
        for (const el of visible) {
            const r = el.getBoundingClientRect();
            const p = el.dataset.scrub === 'top' ? clamp(-r.top / r.height) : clamp((vh - r.top) / (vh + r.height));
            el.style.setProperty('--p', p.toFixed(4));
        }
    }

    if (dock && hero) {
        const pastHero = hero.getBoundingClientRect().bottom < vh * 0.25;
        const on = pastHero && dockHidden.size === 0 && !document.querySelector('.sx-menu.is-open');
        dock.classList.toggle('is-on', on);
        dock.setAttribute('aria-hidden', on ? 'false' : 'true');
        dock.querySelector('a')?.setAttribute('tabindex', on ? '0' : '-1');
    }
};
const request = () => {
    if (!ticking) {
        ticking = true;
        requestAnimationFrame(update);
    }
};

if ('IntersectionObserver' in window) {
    const so = new IntersectionObserver(
        (entries) => {
            for (const e of entries) e.isIntersecting ? visible.add(e.target) : visible.delete(e.target);
            request();
        },
        { rootMargin: '15% 0px' },
    );
    scrubs.forEach((el) => so.observe(el));

    // El dock no debe estorbar mientras el visitante agenda o lee los datos de contacto.
    const dockIo = new IntersectionObserver((entries) => {
        for (const e of entries) e.isIntersecting ? dockHidden.add(e.target) : dockHidden.delete(e.target);
        request();
    });
    dockHide.forEach((el) => dockIo.observe(el));
}
addEventListener('scroll', request, { passive: true });
addEventListener('resize', request, { passive: true });
update();

/* ───── Menú móvil ───── */
const menu = document.querySelector('[data-menu]');
const burger = document.querySelector('[data-menu-toggle]');
const setMenu = (open) => {
    if (!menu || !burger) return;
    menu.classList.toggle('is-open', open);
    menu.toggleAttribute('inert', !open);
    burger.setAttribute('aria-expanded', String(open));
    burger.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
    root.classList.toggle('is-locked', open);
    request();
};
burger?.addEventListener('click', () => setMenu(burger.getAttribute('aria-expanded') !== 'true'));
menu?.querySelectorAll('[data-menu-link]').forEach((a) => a.addEventListener('click', () => setMenu(false)));
addEventListener('keydown', (e) => e.key === 'Escape' && setMenu(false));
matchMedia('(min-width: 900px)').addEventListener('change', (e) => e.matches && setMenu(false));

/* ───── Detalle de servicio ───── */
const modal = document.querySelector('[data-modal]');
const modalContent = modal?.querySelector('[data-modal-content]');
let opener = null;
const closeModal = () => modal?.open && modal.close();

document.addEventListener('click', (e) => {
    const detalle = e.target.closest('[data-detalle]');
    if (detalle && modal) {
        const tpl = document.querySelector(`template[data-svc="${detalle.dataset.detalle}"]`);
        if (!tpl) return;
        opener = detalle;
        modalContent.replaceChildren(tpl.content.cloneNode(true));
        modal.showModal();
        root.classList.add('is-locked');
        modal.scrollTop = 0;
        return;
    }
    if (e.target.closest('[data-modal-close]') || e.target === modal) closeModal(); // clic en el fondo
});
modal?.addEventListener('close', () => {
    root.classList.remove('is-locked');
    opener?.focus({ preventScroll: true });
});

/* ───── Servicio → agenda (Livewire) ───── */
const book = document.querySelector('[data-book]');
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-agendar]');
    if (!btn || !book) return;
    e.preventDefault();
    closeModal();

    const wireEl = book.querySelector('[wire\\:id]');
    const comp = wireEl && window.Livewire?.find(wireEl.getAttribute('wire:id'));
    comp?.set('servicio', String(btn.dataset.agendar));

    // Mientras dura el desplazamiento, la agenda no debe mover la vista por su cuenta.
    root.dataset.sxJump = '1';
    setTimeout(() => delete root.dataset.sxJump, 1400);
    book.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
});

/* Cada paso nuevo de la agenda entra a la vista sin saltos bruscos. */
window.sxStep = (el) => {
    if (root.dataset.sxJump) return;
    requestAnimationFrame(() => el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'nearest' }));
};
