/* ------------------------------------------------------------------
 | Compression des images AVANT l'envoi du formulaire (≤ 500 Ko)
 |
 | • S'applique automatiquement à tout <input type="file" accept="image/...">.
 |   Pour l'exclure : ajouter l'attribut data-no-compress.
 | • Dès que l'utilisateur choisit un fichier, l'image est redimensionnée
 |   (1600 px de large max) puis réencodée (WebP, sinon JPEG) en baissant la
 |   qualité, puis la taille, jusqu'à peser 500 Ko au plus.
 | • Le champ reçoit les fichiers compressés : les aperçus Alpine (@change)
 |   et l'envoi du formulaire utilisent donc la version légère.
 | • Si l'utilisateur valide pendant la compression, l'envoi attend la fin.
 | • En cas d'échec (navigateur trop ancien, image illisible), le fichier
 |   d'origine est conservé : le serveur le compresse de toute façon.
 * ------------------------------------------------------------------*/

const CONFIG = {
    maxBytes: 500 * 1024,
    maxWidth: 1600,
    minWidth: 600,
    qualities: [0.8, 0.7, 0.6, 0.5],
    shrink: 0.8,
};

const SELECTOR = 'input[type="file"][accept*="image"]:not([data-no-compress])';
const SKIP_TYPES = ['image/gif', 'image/svg+xml'];
const REDISPATCHED = Symbol('compressed');

/** Compressions en cours, par formulaire. */
const pending = new WeakMap();

let webpSupported = null;

function canvasToBlob(canvas, type, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
}

async function supportsWebp() {
    if (webpSupported === null) {
        const c = document.createElement('canvas');
        c.width = c.height = 1;
        const blob = await canvasToBlob(c, 'image/webp', 0.8);
        webpSupported = !!blob && blob.type === 'image/webp';
    }
    return webpSupported;
}

/** Charge l'image en respectant l'orientation EXIF (photos de téléphone). */
async function loadImage(file) {
    if ('createImageBitmap' in window) {
        try {
            return await createImageBitmap(file, { imageOrientation: 'from-image' });
        } catch { /* repli ci-dessous */ }
    }

    const url = URL.createObjectURL(file);
    try {
        const img = new Image();
        img.decoding = 'async';
        img.src = url;
        await img.decode();
        return img;
    } finally {
        URL.revokeObjectURL(url);
    }
}

/** @returns {Promise<File>} le fichier compressé, ou l'original s'il est déjà assez léger. */
export async function compressImage(file, options = {}) {
    const cfg = { ...CONFIG, ...options };

    if (!file.type.startsWith('image/') || SKIP_TYPES.includes(file.type) || file.size <= cfg.maxBytes) {
        return file;
    }

    const source = await loadImage(file);
    const srcWidth = source.width;
    const srcHeight = source.height;
    const type = (await supportsWebp()) ? 'image/webp' : 'image/jpeg';
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');

    let width = Math.min(cfg.maxWidth, srcWidth);
    let smallest = null;

    try {
        while (true) {
            canvas.width = width;
            canvas.height = Math.max(1, Math.round((srcHeight * width) / srcWidth));

            if (type === 'image/jpeg') {
                // Le JPEG n'a pas de transparence : fond blanc plutôt que noir.
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
            } else {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
            }
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(source, 0, 0, canvas.width, canvas.height);

            for (const q of cfg.qualities) {
                const blob = await canvasToBlob(canvas, type, q);
                if (!blob) continue;
                if (!smallest || blob.size < smallest.size) smallest = blob;
                if (blob.size <= cfg.maxBytes) return toFile(blob, file.name, type);
            }

            width = Math.floor(width * cfg.shrink);
            if (width < cfg.minWidth) break;
        }
    } finally {
        source.close?.();
    }

    // Cas extrême : on garde la version la plus légère obtenue (le serveur finira le travail).
    return smallest && smallest.size < file.size ? toFile(smallest, file.name, type) : file;
}

function toFile(blob, originalName, type) {
    const ext = type === 'image/webp' ? 'webp' : 'jpg';
    const base = originalName.replace(/\.[^.]+$/, '') || 'image';
    return new File([blob], `${base}.${ext}`, { type, lastModified: Date.now() });
}

function setBusy(form, busy) {
    form.dataset.compressing = busy ? '1' : '';
    // form.elements inclut aussi les boutons placés hors du <form> avec form="...".
    Array.from(form.elements).filter((el) => el.type === 'submit').forEach((btn) => {
        if (busy) {
            if (btn.dataset.compressLabel === undefined) {
                btn.dataset.compressLabel = btn.innerHTML;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Compression des images…';
            }
            btn.disabled = true;
        } else if (btn.dataset.compressLabel !== undefined) {
            btn.innerHTML = btn.dataset.compressLabel;
            delete btn.dataset.compressLabel;
            btn.disabled = false;
        }
    });
}

async function handleInput(input) {
    const originals = Array.from(input.files || []);
    if (!originals.length || typeof DataTransfer === 'undefined') {
        return;
    }

    const compressed = await Promise.all(
        originals.map((f) => compressImage(f).catch((err) => {
            console.warn('[compression image] fichier d\'origine conservé :', f.name, err);
            return f;
        })),
    );

    const dt = new DataTransfer();
    compressed.forEach((f) => dt.items.add(f));
    input.files = dt.files;

    if (compressed.some((f, i) => f !== originals[i])) {
        const before = originals.reduce((s, f) => s + f.size, 0);
        const after = compressed.reduce((s, f) => s + f.size, 0);
        console.info(`[compression image] ${input.name} : ${Math.round(before / 1024)} Ko → ${Math.round(after / 1024)} Ko`);
    }
}

// 1. Interception du choix de fichier (phase de capture : avant Alpine).
document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches(SELECTOR) || event[REDISPATCHED]) {
        return;
    }

    // On bloque l'événement d'origine ; il est relancé une fois les fichiers compressés.
    event.stopImmediatePropagation();

    const form = input.form;
    const job = handleInput(input)
        .catch((err) => console.warn('[compression image]', err))
        .finally(() => {
            const evt = new Event('change', { bubbles: true });
            evt[REDISPATCHED] = true;
            input.dispatchEvent(evt);
        });

    if (form) {
        const jobs = pending.get(form) || new Set();
        jobs.add(job);
        pending.set(form, jobs);
        setBusy(form, true);
        job.finally(() => {
            jobs.delete(job);
            if (!jobs.size) setBusy(form, false);
        });
    }
}, true);

// 2. Envoi du formulaire pendant une compression : on attend la fin puis on renvoie.
document.addEventListener('submit', (event) => {
    const form = event.target;
    const jobs = pending.get(form);
    if (!jobs || !jobs.size) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;

    Promise.allSettled([...jobs]).then(() => {
        setBusy(form, false);
        form.requestSubmit ? form.requestSubmit(submitter && submitter.form === form ? submitter : undefined) : form.submit();
    });
}, true);
