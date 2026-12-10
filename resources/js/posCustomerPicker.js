const normalize = value => String(value ?? '').normalize('NFKC').toLocaleLowerCase().replace(/[\s\p{P}]/gu, '');

export function matchPosCustomers(options, query, limit = 80) {
    const search = normalize(query);
    return options.filter(option => !search || normalize(option.label).includes(search)).slice(0, limit);
}

export function posCustomerPicker() {
    return {
        open: false, query: '', activeIndex: 0, options: [],
        init() {
            this.$watch('cart.customerId', () => this.close());
        },
        get selectedLabel() {
            if (this.cart.customerId === 'new') return 'New: ' + this.cart.customerName;
            return [...this.$refs.select.options].find(option => option.value === String(this.cart.customerId))?.textContent.trim() || 'Walk-in Customer';
        },
        get staffSelected() { return String(this.cart.customerId).startsWith('staff:'); },
        get matches() { return matchPosCustomers(this.options, this.query); },
        show() {
            if (this.open) return;
            this.options = [...this.$refs.select.options].filter(option => option.value !== 'new' || this.cart.customerName)
                .map(option => ({value: option.value, label: option.value === 'new' ? 'New: ' + this.cart.customerName : option.textContent.trim(), staff: option.dataset.kind === 'staff'}));
            this.query = ''; this.activeIndex = 0; this.open = true;
        },
        close() { this.open = false; this.query = ''; this.activeIndex = 0; },
        choose(option) {
            this.cart.customerId = option.value;
            this.close();
        },
        chooseActive() {
            if (!this.open) { this.show(); return; }
            const option = this.matches[this.activeIndex];
            if (option) this.choose(option);
        },
        move(direction) {
            if (!this.open) { this.show(); return; }
            const length = this.matches.length;
            if (!length) return;
            this.activeIndex = (this.activeIndex + direction + length) % length;
            this.$nextTick(() => this.$refs.results.querySelector(`[data-option-index="${this.activeIndex}"]`)?.scrollIntoView({block: 'nearest'}));
        },
    };
}

if (typeof window !== 'undefined') window.posCustomerPicker = posCustomerPicker;
