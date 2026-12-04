/*
 * Combobox Catégorie Boutique (x-shop-category-picker) :
 * - Fonctionne comme un dropdown classique (bouton chevron / clic pour tout voir)
 * - Filtre en direct à la saisie (insensible à la casse et aux accents)
 * - Propose « + Créer la catégorie "…" » si le nom saisi n'existe pas encore,
 *   et synchronise `shop_category_id` + `category_name` pour création automatique
 *   côté serveur lors de l'enregistrement.
 */

const normalizeText = (value) => String(value ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim()
    .toLowerCase();

export default function shopCategoryPicker({ categories = [], initialId = '', initialName = '' } = {}) {
    return {
        categories: Array.isArray(categories) ? categories : [],
        selectedId: initialId !== null && initialId !== undefined ? String(initialId) : '',
        query: initialName ? String(initialName) : '',
        open: false,
        activeIndex: null,

        init() {
            if (this.selectedId !== '' && this.query === '') {
                const found = this.categories.find((c) => String(c.id) === this.selectedId);
                if (found) {
                    this.query = found.name;
                }
            }
        },

        get filteredCategories() {
            const term = normalizeText(this.query);
            if (! term) {
                return this.categories;
            }
            // Si la saisie correspond exactement à la catégorie déjà sélectionnée,
            // montrer toute la liste à l'ouverture comme un <select> classique.
            const current = this.selectedCategory;
            if (current && normalizeText(current.name) === term) {
                return this.categories;
            }
            return this.categories.filter((c) => normalizeText(c.name).includes(term));
        },

        get selectedCategory() {
            if (! this.selectedId) return null;
            return this.categories.find((c) => String(c.id) === this.selectedId) ?? null;
        },

        get trimmedQuery() {
            return String(this.query ?? '').trim();
        },

        get exactMatch() {
            const term = normalizeText(this.trimmedQuery);
            if (! term) return null;
            return this.categories.find((c) => normalizeText(c.name) === term) ?? null;
        },

        get canCreateNew() {
            return this.trimmedQuery !== '' && ! this.exactMatch;
        },

        get optionCount() {
            return this.filteredCategories.length + (this.canCreateNew ? 1 : 0);
        },

        get activeDescendant() {
            if (this.activeIndex === null) return null;
            return `${this.$id('shop-cat-opt')}-${this.activeIndex}`;
        },

        onInput() {
            this.open = true;
            this.activeIndex = null;
            const exact = this.exactMatch;
            this.selectedId = exact ? String(exact.id) : '';
            this.$refs.input?.setCustomValidity('');
        },

        openList() {
            this.open = true;
            this.activeIndex = null;
        },

        toggleList() {
            if (this.open) {
                this.close();
            } else {
                this.openList();
                this.$refs.input?.focus();
            }
        },

        close() {
            this.open = false;
            this.activeIndex = null;
            const exact = this.exactMatch;
            if (exact) {
                this.selectedId = String(exact.id);
                this.query = exact.name;
            }
        },

        clear() {
            this.selectedId = '';
            this.query = '';
            this.activeIndex = null;
            this.open = true;
            this.$refs.input?.focus();
        },

        selectCategory(category) {
            this.selectedId = String(category.id);
            this.query = category.name;
            this.open = false;
            this.activeIndex = null;
            this.$refs.input?.setCustomValidity('');
        },

        confirmNewCategory() {
            const name = this.trimmedQuery;
            if (! name) return;
            this.selectedId = '';
            this.query = name;
            this.open = false;
            this.activeIndex = null;
            this.$refs.input?.setCustomValidity('');
        },

        onArrowDown() {
            if (! this.open) {
                this.openList();
                return;
            }
            if (this.optionCount === 0) return;
            this.activeIndex = this.activeIndex === null
                ? 0
                : (this.activeIndex + 1) % this.optionCount;
        },

        onArrowUp() {
            if (! this.open || this.optionCount === 0) return;
            this.activeIndex = this.activeIndex === null
                ? this.optionCount - 1
                : (this.activeIndex - 1 + this.optionCount) % this.optionCount;
        },

        onEnter() {
            if (! this.open) return;
            if (this.activeIndex !== null) {
                const list = this.filteredCategories;
                if (this.activeIndex < list.length) {
                    this.selectCategory(list[this.activeIndex]);
                    return;
                }
                if (this.canCreateNew && this.activeIndex === list.length) {
                    this.confirmNewCategory();
                    return;
                }
            }
            if (this.exactMatch) {
                this.selectCategory(this.exactMatch);
            } else if (this.canCreateNew) {
                this.confirmNewCategory();
            }
        },
    };
}
