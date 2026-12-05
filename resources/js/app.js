import './bootstrap';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { registerChat } from './chat';
import { registerSearch } from './search';
import { registerCarousels } from './carousels';

registerChat(Alpine);
registerSearch(Alpine);
registerCarousels(Alpine);

// Product gallery: thumbnails swap the main image; arrow keys navigate; click opens the zoom view.
Alpine.data('gallery', (count) => ({
    active: 0,
    count,
    zoom: false,
    init() { this.$watch('active', () => this.reveal()); },
    go(i) { this.active = (i + this.count) % this.count; },
    open(i) { this.active = i; this.zoom = true; },
    // Scroll only the thumbnail rail (never the page) so the active thumbnail is in view.
    reveal() {
        const rail = this.$refs.rail;
        const thumb = rail?.querySelector(`[data-index="${this.active}"]`);
        if (!thumb) return;
        const vertical = rail.scrollHeight > rail.clientHeight;
        const [pos, size, view, at] = vertical
            ? [thumb.offsetTop, thumb.offsetHeight, rail.clientHeight, rail.scrollTop]
            : [thumb.offsetLeft, thumb.offsetWidth, rail.clientWidth, rail.scrollLeft];
        if (pos >= at && pos + size <= at + view) return;
        const target = pos - (view - size) / 2;
        rail.scrollTo({ [vertical ? 'top' : 'left']: target, behavior: 'smooth' });
    },
}));

// Image protection (deterrent only — screenshots and dev tools can't be blocked): no context
// menu or drag-to-desktop on product images. The real controls are server-side watermarking
// and the signed, access-checked media route.
const isProtected = (el) => el instanceof Element && (el.matches('img.protected-img') || el.closest('[data-protected]'));
document.addEventListener('contextmenu', (e) => { if (isProtected(e.target)) e.preventDefault(); });
document.addEventListener('dragstart', (e) => { if (isProtected(e.target)) e.preventDefault(); });

// Gentle section reveal: elements with .reveal fade up once as they scroll into view. Without
// IntersectionObserver (or with reduced motion, handled in CSS) they are simply visible.
function initReveal() {
    const els = document.querySelectorAll('.reveal');
    if (!('IntersectionObserver' in window)) { els.forEach((el) => el.classList.add('is-in')); return; }
    const io = new IntersectionObserver((entries) => {
        entries.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
    }, { rootMargin: '0px 0px -8% 0px' });
    els.forEach((el) => io.observe(el));
}
document.addEventListener('DOMContentLoaded', initReveal);

// Self-hosted fonts and images referenced from Blade (e.g. <link rel="preload">) must be
// processed by Vite so Vite::asset() can resolve their fingerprinted URLs.
import.meta.glob(['../fonts/web/*.woff2']);

Livewire.start();
