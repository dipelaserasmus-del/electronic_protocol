// FR03: «Ονομασίες αποστολέων»: a CSV saved by Excel is read here into the box of «Πολλοί μαζί», where the administrator sees it
// before adding it; the file itself is not sent. Excel in Greek saves «CSV» in windows-1253 unless UTF-8 is chosen.
function sendersFile() {
    return {
        problem: '',
        async read(input) {
            const file = input.files[0];
            this.problem = '';
            if (!file) return;
            if (file.size > 1024 * 1024) {
                this.problem = 'Το αρχείο είναι πολύ μεγάλο για λίστα αποστολέων.';
            } else {
                const bytes = await file.arrayBuffer();
                let text;
                try {
                    text = new TextDecoder('utf-8', { fatal: true }).decode(bytes);
                } catch {
                    text = new TextDecoder('windows-1253').decode(bytes);
                }
                if (text.includes('\0')) this.problem = 'Αυτό δεν είναι CSV. Στο Excel: Αποθήκευση ως → CSV.';
                else {
                    this.$wire.set('manyErrors', [], false);   // they were about what the box had before
                    this.$wire.set('many', text);
                }
            }
            input.value = '';
        },
    };
}

const register = () => window.Alpine.data('sendersFile', sendersFile);
if (window.Alpine) register();
document.addEventListener('alpine:init', register);
