// AR05: the box of what ΑΡΙΑΔΝΗ, the archive of old years, finds for the same search (resources/views/search/ariadne.blade.php).
// The results are drawn first; then the slot <div x-data="ariadneHint" data-url="/search/ariadne?…" hidden> asks the
// application (same origin: ΑΡΙΑΔΝΗ is asked by the server, App\Http\Controllers\AriadneCountController) and shows the
// box only when the answer is one (200). Anything else (204, an error, offline) leaves the slot hidden, silently. A page
// without the slot asks nothing.
function ariadneHint() {
    return {
        init() {
            const el = this.$el;
            const url = el.dataset.url;
            if (!url) return;
            fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
                .then(r => (r.status === 200 ? r.text() : null))
                .then(html => {
                    if (!html) return;
                    el.innerHTML = html;   // the server's own escaped HTML
                    el.hidden = false;
                })
                .catch(() => {});
        },
    };
}

const register = () => window.Alpine.data('ariadneHint', ariadneHint);
if (window.Alpine) register();
document.addEventListener('alpine:init', register);
