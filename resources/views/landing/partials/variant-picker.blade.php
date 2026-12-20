{{--
    Sélecteur de taille / pointure et de couleur, à placer DANS le composant Alpine `productPage`
    (il utilise `choices` et `choose()`). Un groupe par produit qui demande un choix :
    le produit lui-même, ou chaque sous-produit d'un package.

    Chaque variante est une combinaison (ex. « 42 · Noir ») avec son stock : le client choisit
    la taille puis la couleur, et le composant retrouve la variante correspondante.
--}}
@php $holders = $product->variantHolders(); @endphp

@if ($holders->isNotEmpty())
    <div id="variant-picker" class="mt-6 flex flex-col gap-5 scroll-mt-28">
        @foreach ($holders as $holder)
            @php
                $options = $holder->selectableVariants();
                $combos  = $options->map(fn ($v) => [
                    'id'      => $v->id,
                    'value'   => $v->value,
                    'color'   => $v->color,
                    'hex'     => $v->color_hex,
                    'soldOut' => $product->track_stock && $v->stock <= 0,
                ])->values();
            @endphp

            <fieldset x-data="variantChooser(@js($holder->id), @js($combos))">
                @if ($product->isPackage())
                    <legend class="mb-2 text-sm font-semibold">{{ $holder->name }}</legend>
                @endif

                @if ($options->isEmpty())
                    <p class="text-sm text-red-600">Momentanément indisponible.</p>
                @else
                    {{-- Taille / pointure --}}
                    <template x-if="sizes.length">
                        <div class="mb-4">
                            <p class="mb-2 text-xs uppercase tracking-wider font-semibold text-ink-muted">
                                Choisissez votre {{ $holder->variant_type ?? 'taille' }}
                                <span x-show="size" x-cloak class="normal-case tracking-normal text-ink">: <span x-text="size"></span></span>
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="s in sizes" :key="s">
                                    <button type="button"
                                            @click="pickSize(s)"
                                            :disabled="!sizeAvailable(s)"
                                            :aria-pressed="size === s"
                                            :title="sizeAvailable(s) ? '' : 'Épuisé'"
                                            :class="[
                                                size === s ? 'bg-ink text-ivory-50 ring-ink' : 'bg-white ring-ink/15 hover:ring-ink/40',
                                                sizeAvailable(s) ? '' : 'opacity-40 line-through cursor-not-allowed',
                                                size === s || !color || available(s, color) ? '' : 'border border-dashed border-ink/30',
                                            ]"
                                            class="min-w-[3rem] h-11 px-3 rounded-xl ring-1 text-sm font-semibold transition-colors"
                                            x-text="s"></button>
                                </template>
                            </div>
                        </div>
                    </template>

                    {{-- Couleur --}}
                    <template x-if="colors.length">
                        <div>
                            <p class="mb-2 text-xs uppercase tracking-wider font-semibold text-ink-muted">
                                Choisissez votre couleur
                                <span x-show="color" x-cloak class="normal-case tracking-normal text-ink">: <span x-text="color"></span></span>
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="c in colors" :key="c.name">
                                    <button type="button"
                                            @click="pickColor(c.name)"
                                            :disabled="!colorAvailable(c.name)"
                                            :aria-pressed="color === c.name"
                                            :aria-label="c.name"
                                            :title="c.name + (colorAvailable(c.name) ? (size && !available(size, c.name) ? ' (épuisé dans cette taille)' : '') : ' (épuisé)')"
                                            :class="[
                                                color === c.name ? 'ring-2 ring-ink' : 'ring-1 ring-ink/15 hover:ring-ink/40',
                                                colorAvailable(c.name) ? '' : 'opacity-40 cursor-not-allowed',
                                                size && !available(size, c.name) ? 'opacity-50' : '',
                                            ]"
                                            class="h-11 pl-1.5 pr-3 rounded-xl bg-white text-sm font-semibold transition-colors inline-flex items-center gap-2">
                                        <span class="w-8 h-8 rounded-lg ring-1 ring-ink/10 shrink-0"
                                              :style="c.hex ? `background:${c.hex}` : 'background:repeating-linear-gradient(45deg,#e5e7eb 0 4px,#fff 4px 8px)'"></span>
                                        <span x-text="c.name" :class="colorAvailable(c.name) ? '' : 'line-through'"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    {{-- Combinaison choisie mais épuisée --}}
                    <p x-show="unavailableCombo" x-cloak class="mt-2 text-sm text-red-600">
                        <span x-text="`${size} en ${color}`"></span> est épuisé. Choisissez une autre {{ $holder->variant_type ? $holder->variant_type . ' ou une autre ' : '' }}couleur.
                    </p>
                @endif
            </fieldset>
        @endforeach
    </div>

    @once
    <script>
        /**
         * Choix taille + couleur d'un produit. `combos` = variantes proposées :
         * [{ id, value, color, hex, soldOut }]. Met à jour `choices` du composant parent
         * (productPage) avec l'id de la variante correspondante, ou null si incomplète.
         */
        document.addEventListener('alpine:init', () => {
            Alpine.data('variantChooser', (holderId, combos) => ({
                size: null,
                color: null,

                get sizes() {
                    return [...new Set(combos.map(c => c.value).filter(v => v !== null && v !== ''))];
                },
                get colors() {
                    const seen = new Map();
                    combos.forEach(c => { if (c.color && !seen.has(c.color)) seen.set(c.color, { name: c.color, hex: c.hex }); });
                    return [...seen.values()];
                },
                match(size, color) {
                    return combos.find(c =>
                        (!this.sizes.length || c.value === size) && (!this.colors.length || c.color === color)) || null;
                },
                available(size, color) {
                    const m = this.match(size, color);
                    return !!m && !m.soldOut;
                },
                sizeAvailable(s)  { return combos.some(c => c.value === s && !c.soldOut); },
                colorAvailable(n) { return combos.some(c => c.color === n && !c.soldOut); },

                get unavailableCombo() {
                    return this.sizes.length && this.colors.length && this.size && this.color
                        && !this.available(this.size, this.color);
                },

                pickSize(s)  { this.size = s;  this.sync(); },
                pickColor(n) { this.color = n; this.sync(); },

                sync() {
                    const ready = (!this.sizes.length || this.size) && (!this.colors.length || this.color);
                    const m = ready ? this.match(this.size, this.color) : null;
                    this.choose(holderId, m && !m.soldOut ? m.id : null);
                },

                init() {
                    // Une seule possibilité disponible : présélectionnée
                    const sizes  = this.sizes.filter(s => this.sizeAvailable(s));
                    const colors = this.colors.filter(c => this.colorAvailable(c.name));
                    if (sizes.length === 1)  this.size  = sizes[0];
                    if (colors.length === 1) this.color = colors[0].name;
                    if (this.size || this.color) this.sync();
                },
            }));
        });
    </script>
    @endonce
@endif
