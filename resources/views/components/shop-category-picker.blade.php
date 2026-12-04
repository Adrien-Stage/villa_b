@props([
    'categories',
    'selectedId' => null,
    'categoryName' => null,
    'required' => true,
])

@php
    $initialId = old('shop_category_id', $selectedId);
    $initialName = old('category_name', $categoryName);
    if (($initialName === null || $initialName === '') && $initialId) {
        $initialName = collect($categories)->firstWhere('id', (int) $initialId)?->name ?? '';
    }
    $options = collect($categories)
        ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])
        ->values()
        ->all();
    $hasError = $errors->has('shop_category_id') || $errors->has('category_name');
@endphp

<div x-data="shopCategoryPicker({
         categories: @js($options),
         initialId: @js($initialId ?? ''),
         initialName: @js($initialName ?? ''),
     })"
     @click.outside="close()"
     @keydown.escape.prevent="close()"
     class="relative">

    <div class="mb-2 flex items-center justify-between gap-2">
        <label :id="$id('shop-cat-label')" :for="$id('shop-cat-input')" class="block text-sm font-medium text-primary">
            Catégorie {{ $required ? '*' : '' }}
        </label>
        <span x-show="canCreateNew && !selectedId" x-cloak
              class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
            Nouvelle catégorie à créer
        </span>
    </div>

    <input type="hidden" name="shop_category_id" :value="selectedId">
    <input type="hidden" name="category_name" :value="trimmedQuery">

    <div class="relative">
        <input type="text"
               :id="$id('shop-cat-input')"
               x-ref="input"
               x-model="query"
               autocomplete="off"
               spellcheck="false"
               @if($required) required @endif
               role="combobox"
               aria-autocomplete="list"
               aria-haspopup="listbox"
               :aria-expanded="open ? 'true' : 'false'"
               :aria-controls="$id('shop-cat-listbox')"
               :aria-labelledby="$id('shop-cat-label')"
               :aria-activedescendant="activeDescendant"
               @focus="openList()"
               @click="open || openList()"
               @input="onInput()"
               @keydown.down.prevent="onArrowDown()"
               @keydown.up.prevent="onArrowUp()"
               @keydown.enter="if (open) { $event.preventDefault(); onEnter(); }"
               placeholder="Choisir ou saisir une nouvelle catégorie..."
               class="w-full rounded-lg border bg-white py-2 pl-4 pr-16 text-sm text-primary focus:border-transparent focus:ring-2 focus:ring-primary {{ $hasError ? 'border-red-500' : 'border-gray-200' }}">

        <div class="absolute inset-y-0 right-0 flex items-center gap-0.5 pr-2">
            <button type="button"
                    x-show="query !== ''"
                    x-cloak
                    @mousedown.prevent
                    @click="clear()"
                    aria-label="Effacer la catégorie"
                    class="rounded p-1 text-primary/40 hover:bg-gray-100 hover:text-primary">
                <i data-lucide="x" class="h-3.5 w-3.5" aria-hidden="true"></i>
            </button>
            <button type="button"
                    tabindex="-1"
                    @mousedown.prevent
                    @click="toggleList()"
                    aria-label="Afficher la liste des catégories"
                    class="rounded p-1 text-primary/50 hover:bg-gray-100 hover:text-primary">
                <i data-lucide="chevron-down" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <ul x-show="open && optionCount > 0"
        x-cloak
        :id="$id('shop-cat-listbox')"
        role="listbox"
        :aria-labelledby="$id('shop-cat-label')"
        class="absolute z-30 mt-1 max-h-60 w-full overflow-auto rounded-lg border border-secondary/25 bg-white py-1 text-sm shadow-lg">
        <template x-for="(category, index) in filteredCategories" :key="category.id">
            <li :id="$id('shop-cat-opt') + '-' + index"
                role="option"
                :aria-selected="(String(category.id) === selectedId).toString()"
                @mousedown.prevent
                @click="selectCategory(category)"
                @mouseenter="activeIndex = index"
                :class="activeIndex === index
                    ? 'bg-primary text-white'
                    : (String(category.id) === selectedId ? 'bg-primary/10 font-semibold text-primary' : 'text-primary hover:bg-gray-50')"
                class="flex cursor-pointer items-center justify-between px-3.5 py-2">
                <span x-text="category.name"></span>
                <span x-show="String(category.id) === selectedId" class="text-xs opacity-75">✓</span>
            </li>
        </template>

        <template x-if="canCreateNew">
            <li :id="$id('shop-cat-opt') + '-' + filteredCategories.length"
                role="option"
                :aria-selected="(activeIndex === filteredCategories.length).toString()"
                @mousedown.prevent
                @click="confirmNewCategory()"
                @mouseenter="activeIndex = filteredCategories.length"
                :class="activeIndex === filteredCategories.length ? 'bg-primary text-white' : 'bg-amber-50/70 text-primary hover:bg-amber-100/70'"
                class="flex cursor-pointer items-center gap-2 border-t border-gray-100 px-3.5 py-2.5 font-medium">
                <span class="text-xs font-bold">+</span>
                <span>Créer la catégorie « <strong x-text="trimmedQuery"></strong> »</span>
            </li>
        </template>
    </ul>

    @error('shop_category_id')
        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
    @enderror
    @error('category_name')
        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
    @enderror
</div>
