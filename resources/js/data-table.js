// Alpine components of <x-data-table>. Import this file from your app's JavaScript entry point.
document.addEventListener('alpine:init', () => {
    /**
     * Position a floating panel next to its trigger using fixed coordinates,
     * so it is never clipped by a scrollable ancestor such as the table body.
     */
    const placePanel = (trigger, panel, align = 'start') => {
        const margin = 8;
        const gap = 4;
        const rect = trigger.getBoundingClientRect();
        const width = panel.offsetWidth;
        const height = panel.scrollHeight;
        const below = window.innerHeight - rect.bottom - margin - gap;
        const above = rect.top - margin - gap;
        const opensBelow = height <= below || below >= above;

        let left = align === 'end' ? rect.right - width : rect.left;
        left = Math.max(margin, Math.min(left, window.innerWidth - width - margin));

        const maxHeight = Math.max(120, opensBelow ? below : above);
        const top = opensBelow ? rect.bottom + gap : Math.max(margin, rect.top - gap - Math.min(height, maxHeight));

        return `left:${left}px;top:${top}px;max-height:${maxHeight}px`;
    };

    /**
     * Position a panel beside a row of another panel, the way a submenu opens.
     */
    const placeBeside = (row, panel) => {
        const margin = 8;
        const gap = 6;
        const rect = row.closest('[data-filter-panel]').getBoundingClientRect();
        const rowRect = row.getBoundingClientRect();
        const width = panel.offsetWidth;
        const height = Math.min(panel.scrollHeight, window.innerHeight - margin * 2);
        const fitsLeft = rect.left - gap - width >= margin;
        const left = fitsLeft ? rect.left - gap - width : Math.min(rect.right + gap, window.innerWidth - width - margin);
        const top = Math.max(margin, Math.min(rowRect.top - 6, window.innerHeight - height - margin));

        return `left:${left}px;top:${top}px;max-height:${window.innerHeight - margin * 2}px`;
    };

    /**
     * The filter menu of `<x-data-table>`: `open` is the panel attached to a button (the list of
     * filters, or the values of one applied filter) and `sub` is the filter whose values are
     * shown beside the list.
     */
    const filterBar = () => ({
        open: null,
        sub: null,
        term: '',
        menuTerm: '',
        anchor: null,
        subAnchor: null,
        stopFollowingUpdates: null,
        bar: null,

        init() {
            // Kept because elements that were clicked can be replaced by the update they trigger,
            // which leaves $root and $refs empty for anything running after that update.
            this.bar = this.$el;

            // A server update can move or resize whatever the open panel is attached to.
            this.stopFollowingUpdates = Livewire.hook('morphed', ({ component }) => {
                if (component.el === this.$wire.$el) {
                    this.place();
                }
            });
        },

        destroy() {
            this.stopFollowingUpdates?.();
        },

        close() {
            this.open = null;
            this.sub = null;
            this.term = '';
            this.menuTerm = '';
            this.anchor = null;
            this.subAnchor = null;
        },

        toggle(key, anchor = null) {
            const next = this.open === key && this.anchor === anchor ? null : key;

            this.close();
            this.open = next;
            this.anchor = anchor;
            this.place();

            if (next === 'menu') {
                Alpine.nextTick(() => this.$refs.menuSearch?.focus());
            }
        },

        /**
         * Send the date, or the "start/end" range, picked in a date filter to the server.
         * A range only counts once both of its ends are picked.
         */
        setDate(key, value) {
            if (value && typeof value === 'object') {
                if (! value.start || ! value.end) {
                    return;
                }

                value = `${value.start}/${value.end}`;
            }

            this.$wire.setFilterDate(key, value ?? '');
        },

        showValues(key, row) {
            if (this.sub === key) {
                return;
            }

            this.sub = key;
            this.subAnchor = row;
            this.term = '';
            this.place();
        },

        isShown(key) {
            return this.open === key || (this.open === 'menu' && this.sub === key);
        },

        // The panels are fixed so no scrolling container clips them.
        place() {
            if (! this.open) {
                return;
            }

            // Alpine shows an element a moment after its condition turns true, so a panel that
            // was just opened has no size yet. Wait until it has one before measuring it.
            const position = (attempt = 0) => {
                if (! this.open) {
                    return;
                }

                const find = (type, key) => this.bar.querySelector(`[data-filter-${type}="${key}"]`);
                const apply = (panel, style) =>
                    style.split(';').forEach((declaration) => {
                        const [property, value] = declaration.split(':');

                        // Set on the element itself: binding a shared style string would wipe x-show's display.
                        panel.style.setProperty(property, value);
                    });

                const anchor = this.anchor?.isConnected ? this.anchor : find('anchor', this.open);
                const panel = find('panel', this.open);
                const subPanel = this.open === 'menu' && this.sub ? find('panel', this.sub) : null;
                const isLaidOut = (element) => ! element || element.offsetWidth > 0;

                if ((! isLaidOut(panel) || ! isLaidOut(subPanel)) && attempt < 10) {
                    setTimeout(() => position(attempt + 1), 16);

                    return;
                }

                if (anchor && panel) {
                    apply(panel, placePanel(anchor, panel, this.open === 'menu' && ! this.anchor ? 'end' : 'start'));
                }

                if (subPanel && this.subAnchor?.isConnected) {
                    apply(subPanel, placeBeside(this.subAnchor, subPanel));
                }
            };

            Alpine.nextTick(() => position());
        },
    });

    Alpine.data('dataTableFilterBar', filterBar);

    /**
     * Row selection and bulk actions of `<x-data-table>`. The page keys and the total
     * are read from the table element, which the server keeps up to date.
     */
    Alpine.data('dataTable', () => ({
        table: null,
        lastToggledIndex: null,
        pending: { key: '', title: '', message: '' },

        init() {
            this.table = this.$el;
        },

        get pageKeys() {
            return JSON.parse(this.table.dataset.pageKeys);
        },

        get total() {
            return Number(this.table.dataset.total);
        },

        get count() {
            return this.$wire.selectAllResults ? this.total : this.$wire.selected.length;
        },

        get allOnPage() {
            return this.pageKeys.length > 0 && this.pageKeys.every((key) => this.isSelected(key));
        },

        isSelected(key) {
            return this.$wire.selectAllResults || this.$wire.selected.includes(key);
        },

        selectPage() {
            this.$wire.selected = [...new Set([...this.$wire.selected, ...this.pageKeys])];
        },

        selectAllResults() {
            this.selectPage();
            this.$wire.selectAllResults = true;
        },

        clearSelection() {
            const wasFiltered = this.$wire.showOnlySelected;

            this.$wire.selected = [];
            this.$wire.selectAllResults = false;
            this.$wire.showOnlySelected = false;
            this.lastToggledIndex = null;

            if (wasFiltered) {
                this.$wire.$refresh();
            }
        },

        togglePage() {
            this.count > 0 ? this.clearSelection() : this.selectPage();
        },

        toggleRow(key, index, event) {
            const keys = this.pageKeys;
            let selected = this.$wire.selectAllResults ? [...keys] : [...this.$wire.selected];
            const shouldSelect = ! selected.includes(key);
            const range =
                event.shiftKey && this.lastToggledIndex !== null
                    ? keys.slice(Math.min(index, this.lastToggledIndex), Math.max(index, this.lastToggledIndex) + 1)
                    : [key];

            selected = shouldSelect
                ? [...new Set([...selected, ...range])]
                : selected.filter((selectedKey) => ! range.includes(selectedKey));

            this.$wire.selectAllResults = false;
            this.$wire.selected = selected;
            this.lastToggledIndex = index;

            if (selected.length === 0 && this.$wire.showOnlySelected) {
                this.clearSelection();
            }
        },

        // Runs a bulk action, first opening the page's own modal or asking for confirmation when it has one.
        runAction(element) {
            const { key, modal, confirmTitle, confirmMessage } = element.dataset;

            if (modal) {
                window.Flux.modal(modal).show();
            } else if (confirmTitle) {
                this.pending = { key, title: confirmTitle, message: confirmMessage };
                window.Flux.modal('data-table-confirm').show();
            } else {
                this.$wire.runBulkAction(key);
            }
        },
    }));
});
