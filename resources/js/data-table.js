// Alpine components of <x-data-table>. The table adds this file to its page itself; an app that still
// imports it from its own JavaScript entry point gets it once all the same.
// Wrapped in a function so that a page which ends up with the file twice declares nothing twice.
(() => {
const registerDataTable = () => {
    if (window.dataTableIsRegistered) {
        return;
    }

    window.dataTableIsRegistered = true;

    /**
     * How far down the column headers are moved so that they stay in view: by what the table has
     * scrolled above the line they are held at, `offset` pixels below the top of the window, and
     * never past the end of the table.
     */
    const headerShift = (top, height, headerHeight, offset = 0) =>
        Math.min(Math.max(0, offset - top), Math.max(0, height - headerHeight));

    /**
     * Read `--data-table-sticky-top` from an element as pixels, whatever unit it is given in.
     * A hidden element takes the value as its height, which the browser works out in pixels.
     */
    const stickyTopOf = (element) => {
        const probe = document.createElement('div');

        probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;width:0;height:var(--data-table-sticky-top,0px)';
        element.appendChild(probe);

        const pixels = probe.getBoundingClientRect().height;

        probe.remove();

        return Number.isFinite(pixels) ? pixels : 0;
    };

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
                // The panel is only shown on the next frame, and a hidden field cannot take focus.
                Alpine.nextTick(() => requestAnimationFrame(() => this.$refs.menuSearch?.focus()));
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

        // Opens the values of a filter that has none yet, below the filter button, since such a
        // filter has no chip of its own to hang the panel on.
        pickValue(key) {
            this.close();
            this.open = key;
            this.anchor = this.bar.querySelector('[data-filter-anchor="menu"]');
            this.place();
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
     * Which groups of each table are folded, keyed by the table's key, so that the menu of the
     * toolbar can fold them all as well as the table's own heading. A page reached again with
     * wire:navigate keeps the store it already has.
     */
    if (! Alpine.store('dataTableGroups')) {
        Alpine.store('dataTableGroups', {
            // The folded groups of each table.
            collapsed: {},
            // Every group of each table's results, as the table last drew them.
            groups: {},

            isCollapsed(table, group) {
                return (this.collapsed[table] ?? []).includes(group);
            },

            allCollapsed(table) {
                const groups = this.groups[table] ?? [];

                return groups.length > 0 && groups.every((group) => this.isCollapsed(table, group));
            },

            toggle(table, group) {
                const collapsed = this.collapsed[table] ?? [];

                this.collapsed[table] = collapsed.includes(group)
                    ? collapsed.filter((other) => other !== group)
                    : [...collapsed, group];
            },

            // Folds every group, or opens them all when every one is folded already.
            toggleAll(table) {
                this.collapsed[table] = this.allCollapsed(table)
                    ? []
                    : [...new Set([...(this.collapsed[table] ?? []), ...(this.groups[table] ?? [])])];
            },
        });
    }

    /**
     * The options of a filter that are searched on the server. Nothing is loaded until the panel is
     * first shown. The chosen values always lead the list, whether or not the search finds them.
     */
    Alpine.data('dataTableFilterOptions', (key) => ({
        key,
        query: '',
        found: [],
        labels: {},
        hasMore: false,
        isLoaded: false,
        isSearching: false,
        searches: 0,

        // The labels of the chosen values are rendered by the server, which knows them all.
        get chosen() {
            const chosen = JSON.parse(this.$el.dataset.chosen || '{}');
            const values = (this.$wire.filters?.[this.key]?.values ?? []).map(String);

            return values.map((value) => ({ value, label: chosen[value] ?? this.labels[value] ?? value }));
        },

        get rows() {
            return [...this.chosen, ...this.found.filter((option) => ! this.isChosen(option.value))];
        },

        isChosen(value) {
            return (this.$wire.filters?.[this.key]?.values ?? []).map(String).includes(String(value));
        },

        load() {
            if (! this.isLoaded && ! this.isSearching) {
                this.search();
            }
        },

        async search() {
            const search = ++this.searches;

            this.isSearching = true;

            const result = await this.$wire.searchFilterOptions(this.key, this.query);

            // A slower, older search must not replace the result of a newer one.
            if (search !== this.searches) {
                return;
            }

            this.found = result.options;
            this.hasMore = result.hasMore;
            this.isLoaded = true;
            this.isSearching = false;

            result.options.forEach((option) => {
                this.labels[option.value] = option.label;
            });
        },
    }));

    // The always-visible field that has the focus, as "record:column", or null.
    let focusedField = null;

    /**
     * A cell of `<x-data-table>` whose value is edited in place. Enter or leaving the field
     * saves, Escape gives up, and a value the server refuses keeps the field open with its error.
     */
    Alpine.data('dataTableCell', (record, column, value) => ({
        editing: false,
        saving: false,
        draft: value,
        error: '',

        start() {
            this.draft = value;
            this.error = '';
            this.editing = true;

            // The field is only shown on the next frame, and a hidden field cannot take focus.
            this.$nextTick(() => requestAnimationFrame(() => {
                this.$refs.field.focus();
                this.$refs.field.select?.();
            }));
        },

        cancel() {
            if (this.saving) {
                return;
            }

            this.editing = false;
            this.error = '';
        },

        async save() {
            if (! this.editing || this.saving) {
                return;
            }

            const draft = String(this.draft ?? '');

            if (draft === String(value)) {
                this.cancel();

                return;
            }

            this.saving = true;

            const result = await this.$wire.updateCell(record, column, draft);

            this.saving = false;

            if (result?.error) {
                this.error = result.error;
            } else {
                this.editing = false;
            }
        },
    }));

    /**
     * A cell of `<x-data-table>` that shows its field at all times. Leaving the field saves, Enter
     * leaves it, Escape puts back what was last saved, and a value the server refuses stays in the
     * field with its error. Tab and the arrow keys move along the column, from row to row.
     */
    Alpine.data('dataTableField', (record, column, value, isNumber = false) => ({
        saving: false,
        saved: value,
        draft: value,
        error: '',

        init() {
            // A value changed on the server draws the cell anew. The field that had the focus takes it back.
            if (focusedField === `${record}:${column}` && document.activeElement === document.body) {
                this.$nextTick(() => this.$refs.field.focus());
            }
        },

        enter() {
            focusedField = `${record}:${column}`;

            this.$refs.field.select?.();
        },

        // A field taken off the page loses the focus too, while still on it. A moment later it is gone,
        // which tells it from a field the user left: only that one is saved.
        leave(saves = false) {
            const field = this.$refs.field;

            queueMicrotask(() => {
                if (! field.isConnected) {
                    return;
                }

                if (focusedField === `${record}:${column}`) {
                    focusedField = null;
                }

                if (saves) {
                    this.save();
                }
            });
        },

        revert() {
            this.draft = this.saved;
            this.error = '';

            this.$refs.field.blur();
        },

        // Focus the field of the same column a row further on or back, past every control in between.
        move(event, step) {
            const selector = `td[data-column="${CSS.escape(column)}"] [data-table-field]`;
            const fields = [...this.$el.closest('table').querySelectorAll(selector)];
            const target = fields[fields.indexOf(this.$refs.field) + step];

            // At either end Tab goes on to whatever follows the table, and an arrow key stays put.
            if (target || event.key !== 'Tab') {
                event.preventDefault();
            }

            target?.focus();
        },

        async save() {
            if (this.saving) {
                return;
            }

            // A number may be typed with a decimal comma, which the server would not take.
            const typed = String(this.draft ?? '');
            const draft = isNumber ? typed.trim().replaceAll(',', '.') : typed;

            if (draft === String(this.saved)) {
                this.draft = this.saved;
                this.error = '';

                return;
            }

            this.saving = true;

            try {
                const result = await this.$wire.updateCell(record, column, draft);

                this.error = result?.error ?? '';

                // The same value written differently leaves the cell as it is, so the field is told of it here.
                if (! this.error && this.draft === typed) {
                    this.saved = result?.value ?? draft;
                    this.draft = this.saved;
                }
            } finally {
                this.saving = false;
            }
        },
    }));

    /**
     * Row selection, row actions and bulk actions of `<x-data-table>`. The page keys and the total
     * are read from the table element, which the server keeps up to date.
     */
    Alpine.data('dataTable', () => ({
        table: null,
        lastToggledIndex: null,
        // Every key of the groups whose heading selected them, for the results they were loaded for.
        groupKeys: {},
        groupKeysSignature: '',
        pending: { key: '', scope: 'bulk', record: null, recordTitle: '', title: '', message: '' },

        stopPinningHeader: null,
        stickyTop: 0,

        init() {
            this.table = this.$el;

            // The table scrolls sideways inside a wrapper, which keeps `position: sticky` from holding
            // the column headers at the top of the window. They are shifted down by hand instead.
            const pin = () => this.pinHeader();
            // A bar the page keeps at the top of the window can be taller or lower on another width,
            // so the room left for it is read again when the window is resized, not on every scroll.
            const measure = () => {
                this.stickyTop = stickyTopOf(this.table);
                pin();
            };
            this.groupKeysSignature = this.table.dataset.resultsSignature;
            // The groups the menu of the toolbar folds all at once.
            const shareGroups = () => {
                this.$store.dataTableGroups.groups[this.table.dataset.tableKey] = JSON.parse(this.table.dataset.groupValues || '[]');
            };
            shareGroups();

            const stopFollowingUpdates = Livewire.hook('morphed', ({ component }) => {
                if (component.el === this.$wire.$el) {
                    if (this.table.dataset.resultsSignature !== this.groupKeysSignature) {
                        this.groupKeysSignature = this.table.dataset.resultsSignature;
                        this.groupKeys = {};
                    }

                    shareGroups();
                    pin();
                }
            });

            // The "Undo" button of a notification says which table it belongs to.
            const undo = (event) => {
                if (event.detail?.table === this.table.dataset.tableKey) {
                    this.$wire.undoLast(event.detail.token);
                }
            };

            // The scrollbar at the bottom of the window and the table's own move each other.
            const wrapper = this.table.querySelector(':scope > [data-table-scroll]');
            const scrollbar = this.table.querySelector(':scope > [data-table-scrollbar]');
            const follow = (from, to) => () => {
                if (to && Math.abs(to.scrollLeft - from.scrollLeft) > 1) {
                    to.scrollLeft = from.scrollLeft;
                }
            };

            wrapper?.addEventListener('scroll', follow(wrapper, scrollbar), { passive: true });
            scrollbar?.addEventListener('scroll', follow(scrollbar, wrapper), { passive: true });

            window.addEventListener('scroll', pin, { passive: true });
            window.addEventListener('resize', measure);
            window.addEventListener('data-table-undo', undo);

            this.stopPinningHeader = () => {
                window.removeEventListener('scroll', pin);
                window.removeEventListener('resize', measure);
                window.removeEventListener('data-table-undo', undo);
                stopFollowingUpdates();
            };

            measure();
        },

        destroy() {
            this.stopPinningHeader?.();
        },

        // Shifts the column headers by how far the table has scrolled above the line they are held at:
        // the top of the window, or `--data-table-sticky-top` below it. Never past the end of the
        // table. Also records how wide the visible part of the table is.
        pinHeader() {
            const wrapper = this.table.querySelector(':scope > [data-table-scroll]');
            const header = wrapper?.querySelector('thead');

            if (! header) {
                return;
            }

            const { top, height } = wrapper.getBoundingClientRect();
            const shift = headerShift(top, height, header.offsetHeight, this.stickyTop);

            wrapper.style.setProperty('--data-table-head', `${Math.round(shift)}px`);
            // The details of an open row are as wide as what is visible of the table.
            wrapper.style.setProperty('--data-table-width', `${wrapper.clientWidth}px`);

            this.placeScrollbar(wrapper);
        },

        // Shows the scrollbar at the bottom of the window while the table is wider than its space
        // and its own scrollbar is below the window, and makes it as long as the table is wide.
        placeScrollbar(wrapper) {
            const scrollbar = this.table.querySelector(':scope > [data-table-scrollbar]');

            if (! scrollbar) {
                return;
            }

            const { top, bottom } = wrapper.getBoundingClientRect();
            const isNeeded = wrapper.scrollWidth > wrapper.clientWidth + 1 && bottom > window.innerHeight && top < window.innerHeight;

            scrollbar.style.display = isNeeded ? '' : 'none';

            if (isNeeded) {
                scrollbar.firstElementChild.style.width = `${wrapper.scrollWidth}px`;
                scrollbar.scrollLeft = wrapper.scrollLeft;
            }
        },

        // Folded groups are only remembered until the page is left.
        isCollapsed(group) {
            return this.$store.dataTableGroups.isCollapsed(this.table.dataset.tableKey, group);
        },

        get allCollapsed() {
            return this.$store.dataTableGroups.allCollapsed(this.table.dataset.tableKey);
        },

        toggleAllGroups() {
            this.$store.dataTableGroups.toggleAll(this.table.dataset.tableKey);
        },

        toggleGroup(group) {
            this.$store.dataTableGroups.toggle(this.table.dataset.tableKey, group);
        },

        // Resizes a column while its edge is dragged and saves the width once it is let go.
        startResize(event, column) {
            const header = event.target.closest('th');
            const startX = event.clientX;
            const startWidth = header.getBoundingClientRect().width;
            const minWidth = Number(header.dataset.minWidth) || 60;
            let width = Math.round(startWidth);

            const resize = (moveEvent) => {
                width = Math.max(minWidth, Math.round(startWidth + moveEvent.clientX - startX));

                this.table.querySelectorAll(`[data-column="${column}"]`).forEach((cell) => {
                    cell.style.width = cell.style.minWidth = cell.style.maxWidth = `${width}px`;
                });
            };

            const stop = () => {
                window.removeEventListener('pointermove', resize);

                this.$wire.setColumnWidth(column, width);
            };

            window.addEventListener('pointermove', resize);
            window.addEventListener('pointerup', stop, { once: true });

            event.preventDefault();
        },

        // Opens the page of a clicked row, unless the click was on a control inside it, in the cells
        // that select the row or hold its actions, or the end of selecting text. A middle click, or a
        // click with Ctrl or Cmd held, opens the page in a new tab, as it does on a link.
        openRecord(event) {
            const row = event.currentTarget;
            const url = row.dataset.url;
            const control = event.target.closest(
                'a, button, input, select, textarea, label, [role="menu"], [x-data], td[data-select], td:last-child',
            );

            // The row itself sits inside elements that match, so only one found within the row counts.
            if (! url || (control && row.contains(control) && control !== row) || window.getSelection().toString() !== '') {
                return;
            }

            if (event.type === 'auxclick') {
                if (event.button === 1) {
                    window.open(url, '_blank');
                }

                return;
            }

            event.metaKey || event.ctrlKey ? window.open(url, '_blank') : window.location.assign(url);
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

        // How much of a group is selected: "all", "some" or "none". A group whose size is not known
        // yet, or with rows not loaded, is at most "some" until every key of it has been asked for.
        groupSelection(group, loadedKeys, size) {
            if (this.$wire.selectAllResults) {
                return 'all';
            }

            const keys = this.groupKeys[group] ?? loadedKeys;
            const selectedCount = keys.filter((key) => this.isSelected(key)).length;
            const hasEveryKey = group in this.groupKeys || (size !== null && keys.length >= size);

            if (selectedCount === 0) {
                return 'none';
            }

            return selectedCount === keys.length && hasEveryKey ? 'all' : 'some';
        },

        // Selects every result of a group, also those not loaded yet, or lets them all go when every
        // one is selected. The keys of the rows not loaded are asked of the server once.
        async toggleGroupSelection(group, loadedKeys, size) {
            const shouldSelect = this.groupSelection(group, loadedKeys, size) !== 'all';
            let keys = this.groupKeys[group] ?? loadedKeys;

            if (shouldSelect && ! (group in this.groupKeys) && (size === null || loadedKeys.length < size)) {
                const signature = this.table.dataset.resultsSignature;
                keys = await this.$wire.groupKeys(group);

                if (signature === this.table.dataset.resultsSignature) {
                    this.groupKeys = { ...this.groupKeys, [group]: keys };
                }
            }

            let selected = this.$wire.selectAllResults ? [...this.pageKeys] : [...this.$wire.selected];

            selected = shouldSelect
                ? [...new Set([...selected, ...keys])]
                : selected.filter((selectedKey) => ! keys.includes(selectedKey));

            this.$wire.selectAllResults = false;
            this.$wire.selected = selected;
            this.lastToggledIndex = null;

            if (selected.length === 0 && this.$wire.showOnlySelected) {
                this.clearSelection();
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

        // Runs a bulk action, or the action of one row, first opening the page's own modal
        // or asking for confirmation when it has one. Actions that link somewhere just navigate.
        runAction(element) {
            const { key, record = null, recordTitle = '', modal, confirmTitle, confirmMessage } = element.dataset;
            // An action is for the selected rows, for one row, for the table as a whole, or for the trash.
            const scope = element.dataset.scope ?? (record !== null ? 'row' : 'bulk');

            if (element.hasAttribute('href')) {
                return;
            }

            if (element.dataset.form) {
                // The server opens the form, with its fields at their starting values.
                this.$wire.openActionForm(scope, key, record);
            } else if (modal) {
                window.Flux.modal(modal).show();
            } else if (confirmTitle) {
                this.pending = { key, scope, record, recordTitle, title: confirmTitle, message: confirmMessage };
                window.Flux.modal('data-table-confirm').show();
            } else {
                this.run(key, scope, record);
            }
        },

        confirmPending() {
            window.Flux.modal('data-table-confirm').close();

            this.run(this.pending.key, this.pending.scope, this.pending.record);
        },

        run(key, scope, record = null) {
            if (scope === 'row') {
                this.$wire.runRowAction(key, record);
            } else if (scope === 'header') {
                this.$wire.runHeaderAction(key);
            } else if (scope === 'trash') {
                this.$wire.runTrashAction(key, record);
            } else {
                this.$wire.runBulkAction(key);
            }
        },
    }));
};

// On a page reached later, such as with wire:navigate, Alpine has already started.
if (window.Alpine) {
    registerDataTable();
} else {
    document.addEventListener('alpine:init', registerDataTable);
}
})();
