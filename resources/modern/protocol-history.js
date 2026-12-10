// X03 (owner, 2026-12-10): «Τελευταία αλλαγή» on the protocol page opens the protocol's history in a small popover
// below it, for Διαχειριστής and Υπεύθυνος Πρωτοκόλλου (the server decides: the line is a button only for them, and
// /protocol-history/{id} answers 403 to everyone else). Loaded the first time it opens, again after a save (the
// address carries the time of the last change). A button: Enter / Space / a tap open it; Escape, a click outside or
// the button again close it, and the focus goes back to the button.
function protocolHistory() {
    return {
        open: false,
        loading: false,
        html: '',
        loadedFrom: null,
        toggle() {
            this.open ? this.close() : this.show();
        },
        async show() {
            this.open = true;
            const url = this.$root.dataset.historyUrl;   // Livewire's morph keeps it current after a save
            if (this.loadedFrom === url) return;
            this.loading = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
                this.html = response.ok ? await response.text()
                    : '<div class="text-danger">Το ιστορικό δεν είναι διαθέσιμο.</div>';
                if (response.ok) this.loadedFrom = url;
            } catch {
                this.html = '<div class="text-danger">Το ιστορικό δεν φορτώθηκε. Δοκιμάστε ξανά.</div>';
            } finally {
                this.loading = false;
            }
        },
        close(focus = false) {
            if (!this.open) return;
            this.open = false;
            if (focus) this.$refs.trigger?.focus();
        },
    };
}

const register = () => window.Alpine.data('protocolHistory', protocolHistory);
if (window.Alpine) register();
document.addEventListener('alpine:init', register);
