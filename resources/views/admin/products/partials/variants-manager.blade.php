{{--
    Gestion des variantes d'un produit simple ou d'un sous-produit :
    taille / pointure, couleur, ou les deux (une ligne par combinaison, avec son stock).
    Variables : $holder (Product avec ->variants chargées), $compact (bool, facultatif)
    À placer EN DEHORS de tout autre <form> : le partial contient ses propres formulaires.

    Les formulaires marqués data-variant-form sont envoyés en AJAX (script en bas) :
    le contrôleur renvoie ce même partial rendu à nouveau, qui remplace le bloc sans recharger la page.
    Sans JavaScript, ils fonctionnent comme avant (envoi classique + redirection).

    Mise en page : une grille dont les colonnes sont fixées en style (en-tête et lignes identiques).
    Chaque champ prend toute sa cellule (w-full) : aucune largeur concurrente sur un même élément.
--}}
@php
    $compact   = $compact ?? false;
    $type      = $holder->variant_type;          // 'taille', 'pointure' ou null
    $hasSize   = $type !== null;
    $hasColor  = (bool) $holder->has_colors;
    $plural    = $holder->variantsLabel();       // « tailles et couleurs »…
    $field     = 'block w-full min-w-0 px-3 h-9 rounded-lg border border-transparent focus:border-terracotta-500 focus:ring-2 focus:ring-terracotta-500/20 outline-none transition text-sm';
    $head      = 'text-[10px] uppercase tracking-wider font-semibold text-ink-muted';
    $incomplete = $holder->variants->reject(fn ($v) => $v->isCompleteFor($holder))->count();

    // Colonnes : [taille] [couleur] SKU stock ordre active actions
    $columns = implode(' ', array_filter([
        $hasSize  ? '5.5rem' : null,
        $hasColor ? '13rem' : null,
        'minmax(7rem, 1fr)', '5.5rem', '4.5rem', '3.5rem', '8.5rem',
    ]));
    $grid    = "display:grid;grid-template-columns:{$columns};gap:.5rem;align-items:center";
    $minW    = ($hasSize ? 88 : 0) + ($hasColor ? 208 : 0) + 112 + 88 + 72 + 56 + 136 + 6 * 8 + 16;
@endphp

<div data-variants-manager="{{ $holder->id }}"
     data-compact="{{ $compact ? '1' : '0' }}"
     data-stock="{{ (int) $holder->stock }}"
     data-count="{{ $holder->variants->count() }}">

{{-- Messages de l'envoi AJAX (succès / erreurs) --}}
<div data-variants-flash class="hidden mb-3 px-3 py-2 rounded-lg text-xs font-medium" role="status" aria-live="polite"></div>

@if (! $holder->hasVariants())
    <p class="text-xs text-ink-muted">
        @if ($holder->isItem())
            Ce sous-produit n'a ni taille ni couleur à choisir.
        @else
            Choisissez « Taille » ou « Pointure », et/ou cochez « Couleur », dans le bloc « Tailles / pointures / couleurs » de la colonne de droite, puis enregistrez : la gestion apparaîtra ici.
        @endif
    </p>
@else
    <div class="min-w-0">
        @unless ($compact)
            <div class="mb-4">
                <h2 class="font-display text-lg font-semibold">{{ ucfirst($plural) }} disponibles</h2>
                <p class="text-xs text-ink-muted mt-1">
                    Le stock se gère ici, ligne par ligne
                    @if ($hasSize && $hasColor) (une ligne par combinaison {{ $type }} + couleur, ex. « {{ $type === 'pointure' ? '42' : 'M' }} · Noir »)@endif.
                    Le stock total du produit est la somme des lignes actives
                    (actuellement <strong>{{ $holder->stock }}</strong>).
                    @if ($hasSize && $hasColor)
                        Une {{ $type }} peut avoir plusieurs couleurs : tapez « Rose, Blanc, Noir » dans sa case Couleur et
                        enregistrez, une ligne est créée pour chaque couleur.
                    @endif
                </p>
            </div>
        @endunless

        @if ($incomplete > 0)
            <div class="mb-3 px-3 py-2 rounded-lg bg-amber-50 text-amber-700 text-xs leading-relaxed">
                <i class="fa-solid fa-triangle-exclamation mr-1"></i>
                <strong>{{ $incomplete }} ligne{{ $incomplete > 1 ? 's' : '' }} à compléter</strong>
                ({{ $hasColor ? 'couleur' : '' }}{{ $hasColor && $hasSize ? ' ou ' : '' }}{{ $hasSize ? $type : '' }} manquante) :
                invisible{{ $incomplete > 1 ? 's' : '' }} pour les clients tant qu'elle{{ $incomplete > 1 ? 's ne sont' : ' n\'est' }} pas remplie{{ $incomplete > 1 ? 's' : '' }}.
                @if ($hasSize && $hasColor)
                    Le plus simple : saisissez les {{ $type }}s et les couleurs dans « Ajouter » ci-dessous. Chaque ligne sans couleur
                    reçoit la première couleur et garde son stock ; les autres couleurs sont créées.
                @endif
            </div>
        @endif

        @if ($holder->variants->isEmpty())
            <div class="py-6 text-center bg-ivory-100 rounded-xl mb-4">
                <p class="text-sm text-ink-muted">Aucune variante. Ajoutez-en ci-dessous : le produit ne pourra pas être commandé tant qu'il n'y en a pas.</p>
            </div>
        @else
            {{-- Défilement horizontal sur petit écran plutôt qu'une ligne qui déborde de la page --}}
            <div class="overflow-x-auto -mx-1 px-1 mb-4">
                <div style="min-width: {{ $minW }}px">
                    <div class="px-2 pb-1 {{ $head }}" style="{{ $grid }}">
                        @if ($hasSize)<span>{{ ucfirst($type) }}</span>@endif
                        @if ($hasColor)<span>Couleur</span>@endif
                        <span>SKU</span>
                        <span class="text-center">Stock</span>
                        <span class="text-center">Ordre</span>
                        <span class="text-center">Active</span>
                        <span></span>
                    </div>

                    <ul class="flex flex-col gap-2">
                        {{-- Ordre d'affichage, puis ordre de création : les couleurs ajoutées sur une ligne restent sous leur taille --}}
                        @foreach ($holder->variants->sortBy([['sort_order', 'asc'], ['created_at', 'asc']]) as $variant)
                            @php $complete = $variant->isCompleteFor($holder); @endphp
                            <li class="p-2 rounded-xl bg-ivory-100 {{ $complete ? '' : 'ring-1 ring-amber-300' }} {{ $variant->is_active ? '' : 'opacity-60' }}">
                                <form method="POST" data-variant-form style="{{ $grid }}"
                                      action="{{ route('admin.products.variants.update', [$holder, $variant]) }}">
                                    @csrf @method('PUT')

                                    @if ($hasSize)
                                        <input type="text" name="value" value="{{ $variant->value }}" required maxlength="30"
                                               placeholder="{{ ucfirst($type) }}" aria-label="{{ ucfirst($type) }}"
                                               class="{{ $field }} bg-white font-semibold">
                                    @endif

                                    @if ($hasColor)
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            {{-- Pastille : le sélecteur n'envoie sa teinte que si l'admin la change --}}
                                            <input type="color" value="{{ $variant->color_hex ?? '#ffffff' }}"
                                                   oninput="this.nextElementSibling.value = this.value"
                                                   title="Teinte affichée au client" aria-label="Teinte"
                                                   class="w-9 h-9 shrink-0 rounded-lg border border-ink/10 bg-white p-0.5 cursor-pointer">
                                            <input type="hidden" name="color_hex" value="{{ $variant->color_hex }}">
                                            <input type="text" name="color" value="{{ $variant->color }}" required maxlength="200"
                                                   placeholder="{{ $hasSize ? 'Rose, Blanc…' : 'Couleur' }}" aria-label="Couleur"
                                                   title="Plusieurs couleurs ? Séparez-les par des virgules : une ligne est créée pour chacune"
                                                   class="{{ $field }} bg-white font-semibold {{ $variant->color ? '' : 'ring-1 ring-amber-300' }}">
                                        </div>
                                    @endif

                                    <input type="text" name="sku" value="{{ $variant->sku }}" maxlength="60" placeholder="SKU"
                                           aria-label="SKU" class="{{ $field }} bg-white font-mono">
                                    <input type="number" name="stock" value="{{ $variant->stock }}" required min="0"
                                           aria-label="Stock" class="{{ $field }} bg-white text-center">
                                    <input type="number" name="sort_order" value="{{ $variant->sort_order }}" min="0"
                                           aria-label="Ordre" title="Ordre d'affichage" class="{{ $field }} bg-white text-center">

                                    <label class="flex items-center justify-center cursor-pointer" title="Proposée aux clients">
                                        <input type="checkbox" name="is_active" value="1" {{ $variant->is_active ? 'checked' : '' }}
                                               aria-label="Active"
                                               class="rounded border-ink/20 text-terracotta-500 focus:ring-terracotta-500">
                                    </label>

                                    <div class="flex items-center justify-end gap-1">
                                        <button type="submit" class="px-3 h-9 rounded-lg bg-ink text-ivory-50 text-xs font-semibold hover:bg-terracotta-500 transition-colors disabled:opacity-50">
                                            Enregistrer
                                        </button>
                                        <button type="submit" form="variant-del-{{ $variant->id }}"
                                                class="w-9 h-9 shrink-0 rounded-lg hover:bg-red-50 text-ink-muted hover:text-red-600 flex items-center justify-center transition-colors disabled:opacity-50" title="Supprimer">
                                            <i class="fa-solid fa-trash text-sm"></i>
                                        </button>
                                    </div>
                                </form>

                                <form id="variant-del-{{ $variant->id }}" method="POST" class="hidden" data-variant-form
                                      data-confirm="Supprimer « {{ $variant->shortLabel() ?: 'cette variante' }} » ?"
                                      action="{{ route('admin.products.variants.destroy', [$holder, $variant]) }}">
                                    @csrf @method('DELETE')
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{-- Ajout rapide : toutes les combinaisons taille × couleur sont créées --}}
        <form method="POST" action="{{ route('admin.products.variants.store', $holder) }}" data-variant-form data-variant-add
              x-data="{
                  values: '', colors: '',
                  list(s) { return [...new Set(s.split(/[,;\n\r]+/).map(v => v.trim()).filter(Boolean))] },
                  get total() { return {{ $hasSize ? 'this.list(this.values).length' : '1' }} * {{ $hasColor ? 'this.list(this.colors).length' : '1' }} },
              }"
              class="p-4 rounded-xl ring-1 ring-ink/10 bg-ivory-50">
            @csrf
            <p class="mb-3 text-sm font-semibold">
                Ajouter {{ $hasSize && $hasColor ? "des {$type}s dans une ou plusieurs couleurs" : ($hasSize ? "des {$type}s" : 'une ou plusieurs couleurs') }}
            </p>

            <div class="grid gap-3 {{ $hasSize && $hasColor ? 'md:grid-cols-2' : '' }}">
                @if ($hasSize)
                    <div class="min-w-0">
                        <label class="block {{ $head }} mb-1">{{ ucfirst($type) }}s</label>
                        <input type="text" name="values" required maxlength="500" x-model="values"
                               placeholder="{{ $type === 'pointure' ? '38, 39, 40, 41, 42' : 'S, M, L, XL' }}"
                               class="{{ $field }} bg-white ring-1 ring-ink/10">
                        <p class="mt-1 text-[11px] text-ink-muted">Séparées par des virgules.</p>
                    </div>
                @endif
                @if ($hasColor)
                    <div class="min-w-0">
                        <label class="block {{ $head }} mb-1">Couleurs</label>
                        <input type="text" name="colors" required maxlength="500" x-model="colors"
                               placeholder="Noir, Blanc, Bleu marine"
                               class="{{ $field }} bg-white ring-1 ring-ink/10">
                        <p class="mt-1 text-[11px] text-ink-muted">Autant de couleurs que nécessaire, séparées par des virgules.</p>
                        {{-- Aperçu des couleurs saisies --}}
                        <div class="mt-2 flex flex-wrap gap-1.5" x-show="list(colors).length" x-cloak>
                            <template x-for="c in list(colors)" :key="c">
                                <span class="inline-flex items-center gap-1.5 h-7 pl-1 pr-2.5 rounded-full bg-white ring-1 ring-ink/10 text-xs font-semibold">
                                    <span class="w-5 h-5 rounded-full ring-1 ring-ink/10"
                                          :style="`background:${window.adsColorHex?.(c) ?? 'repeating-linear-gradient(45deg,#e5e7eb 0 3px,#fff 3px 6px)'}`"></span>
                                    <span x-text="c"></span>
                                </span>
                            </template>
                        </div>
                    </div>
                @endif
            </div>

            <div class="mt-3 flex flex-wrap items-end gap-3">
                <div class="w-28">
                    <label class="block {{ $head }} mb-1">Stock chacune</label>
                    <input type="number" name="stock" min="0" value="0" class="{{ $field }} bg-white ring-1 ring-ink/10 text-center">
                </div>
                <button type="submit" class="px-4 h-9 rounded-lg bg-terracotta-500 text-white text-sm font-semibold hover:bg-terracotta-700 transition-colors inline-flex items-center justify-center gap-2 disabled:opacity-50">
                    <i class="fa-solid fa-plus text-xs"></i>
                    <span x-text="total > 1 ? `Ajouter ${total} lignes` : 'Ajouter'">Ajouter</span>
                </button>
                @if ($hasSize && $hasColor)
                    <p class="text-[11px] text-ink-muted flex-1 min-w-[12rem]">
                        Chaque {{ $type }} est créée dans chaque couleur : « 40, 41 » et « Noir, Blanc » donnent 4 lignes.
                    </p>
                @endif
            </div>
            @error('values')<p class="mt-2 text-xs text-red-600">{{ $message }}</p>@enderror
            @error('colors')<p class="mt-2 text-xs text-red-600">{{ $message }}</p>@enderror
            @error('stock')<p class="mt-2 text-xs text-red-600">{{ $message }}</p>@enderror
        </form>
    </div>
@endif
</div>

@once
@push('scripts')
<script>
/* Pastille d'aperçu d'après le nom de la couleur (même table que ProductVariant::COLOR_PRESETS). */
window.adsColorHex = (() => {
    const presets = @js(\App\Models\ProductVariant::COLOR_PRESETS);
    return (name) => presets[String(name).normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .toLowerCase().replace(/[-_]/g, ' ').replace(/\s+/g, ' ').trim()] ?? null;
})();

/*
 * Tailles / pointures sans rechargement.
 * Intercepte les formulaires [data-variant-form], les envoie en fetch (JSON attendu),
 * puis remplace le bloc [data-variants-manager] par le HTML renvoyé par le serveur.
 * Délégation sur document : fonctionne aussi pour les blocs remplacés.
 */
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const showFlash = (root, text, ok) => {
        const box = root?.querySelector('[data-variants-flash]');
        if (!box) return;
        box.textContent = text;
        box.className = 'mb-3 px-3 py-2 rounded-lg text-xs font-medium ' +
            (ok ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-red-50 text-red-700 ring-1 ring-red-200');
        clearTimeout(box._t);
        box._t = setTimeout(() => box.classList.add('hidden'), ok ? 4000 : 8000);
    };

    /* Met à jour ce qui dépend des variantes ailleurs dans la page. */
    const syncPage = (root) => {
        const id = root.dataset.variantsManager;
        const stockInput = document.querySelector('[data-product-stock="' + id + '"]');
        if (stockInput) stockInput.value = root.dataset.stock;
        document.querySelectorAll('[data-variant-count="' + id + '"]')
            .forEach((el) => { el.textContent = root.dataset.count; });
    };

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-variant-form]')) return;

        e.preventDefault();
        if (form.dataset.confirm && !confirm(form.dataset.confirm)) return;
        if (form.dataset.busy) return;

        // Le formulaire de suppression est caché hors de la ligne : on remonte au bloc par l'id du bouton
        const trigger = e.submitter ?? document.querySelector('[form="' + form.id + '"]');
        const root = (trigger ?? form).closest('[data-variants-manager]') ?? form.closest('[data-variants-manager]');
        const buttons = root ? root.querySelectorAll('button') : [];

        const data = new FormData(form);
        if (root?.dataset.compact === '1') data.append('_compact', '1');

        form.dataset.busy = '1';
        buttons.forEach((b) => { b.disabled = true; });

        try {
            const res = await fetch(form.action, {
                method: 'POST', // _method (PUT / DELETE) est dans le FormData
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                body: data,
                credentials: 'same-origin',
            });
            const json = await res.json().catch(() => ({}));

            if (res.ok && json.html) {
                const tpl = document.createElement('template');
                tpl.innerHTML = json.html.trim();
                const fresh = tpl.content.querySelector('[data-variants-manager]');
                if (root && fresh) {
                    root.replaceWith(fresh);
                    syncPage(fresh);
                    showFlash(fresh, json.message ?? 'Enregistré.', json.ok !== false);
                    // Remet le curseur dans le champ d'ajout pour enchaîner
                    if (form.matches('[data-variant-add]')) fresh.querySelector('[data-variant-add] input[name="values"], [data-variant-add] input[name="colors"]')?.focus();
                    return;
                }
            }

            let msg = json.message ?? 'Une erreur est survenue. Réessayez.';
            if (res.status === 419) msg = 'Session expirée : rechargez la page.';
            if (json.errors) msg = Object.values(json.errors).flat().join(' ');
            showFlash(root, msg, false);
        } catch (err) {
            showFlash(root, 'Connexion impossible. Vérifiez votre réseau et réessayez.', false);
        } finally {
            delete form.dataset.busy;
            if (document.contains(form)) buttons.forEach((b) => { b.disabled = false; });
        }
    });
})();
</script>
@endpush
@endonce
