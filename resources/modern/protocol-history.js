// X03 (owner, 2026-12-10): «Τελευταία αλλαγή» on the protocol page opens the protocol's history in a small popover
// below it, for Διαχειριστής and Υπεύθυνος Πρωτοκόλλου (the server decides: the line is a button only for them, and
// /protocol-history/{id} answers 403 to everyone else). Read again each time it opens (review of X03: an attachment
// renamed or removed writes history without changing the protocol). A button: Enter / Space / a tap open it; Escape, a click outside or
// the button again close it, and the focus goes back to the button.
function protocolHistory() {
    return {
        open: false,
        loading: false,
        html: '',
        toggle() {
            this.open ? this.close() : this.show();
        },
        async show() {
            this.open = true;
            const url = this.$root.dataset.historyUrl;
            this.loading = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
                // review of X03: a redirect (a session that expired goes to the sign-in page) is not the history
                this.html = response.ok && !response.redirected ? await response.text()
                    : '<div class="text-danger">Το ιστορικό δεν είναι διαθέσιμο (ίσως χρειάζεται νέα σύνδεση).</div>';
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
