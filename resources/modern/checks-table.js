// A07: the checks page's table (one row per protocol, a column per check): sorted in the browser, so a click on a
// heading does not run the checks again. Each <tr> carries its sort values in data-* attributes; the headings call
// sort('<column>'). Number, date and subject sort ascending first, the checks' columns with the marked rows first.
const collator = new Intl.Collator('el', { sensitivity: 'base', numeric: true });

function checksTable() {
    return {
        column: 'num',
        dir: 'asc',

        sort(column) {
            const text = column === 'subject';
            const first = ['num', 'date', 'subject'].includes(column) ? 'asc' : 'desc';
            this.dir = this.column === column ? (this.dir === 'asc' ? 'desc' : 'asc') : first;
            this.column = column;
            const sign = this.dir === 'asc' ? 1 : -1;
            const body = this.$refs.body;
            const rows = [...body.rows];
            rows.sort((a, b) => {
                const [x, y] = [a.dataset[column] ?? '', b.dataset[column] ?? ''];
                const by = text ? collator.compare(x, y) : Number(x) - Number(y);
                return by * sign || Number(a.dataset.num) - Number(b.dataset.num);   // ties: by number
            });
            rows.forEach(row => body.appendChild(row));
        },

        arrow(column) {
            return this.column === column ? (this.dir === 'asc' ? ' ▲' : ' ▼') : '';
        },

        ariaSort(column) {
            return this.column === column ? (this.dir === 'asc' ? 'ascending' : 'descending') : 'none';
        },
    };
}

// A08: a heading's or a mark's tooltip; disposed of when Livewire replaces the table (an open one would stay on the page)
function checksTip() {
    return {
        // not kept in the component's data: Alpine would wrap it in a proxy, and dispose() fails on a proxied element
        init() { window.bootstrap.Tooltip.getOrCreateInstance(this.$el, { placement: 'top', customClass: 'checks-tooltip' }); },
        destroy() { window.bootstrap.Tooltip.getInstance(this.$el)?.dispose(); },
    };
}

const register = () => { window.Alpine.data('checksTable', checksTable); window.Alpine.data('checksTip', checksTip); };
if (window.Alpine) register();
document.addEventListener('alpine:init', register);
