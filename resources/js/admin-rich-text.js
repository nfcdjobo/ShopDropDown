/*
 * Éditeur de texte riche (Summernote, version « lite » sans Bootstrap) pour les
 * <textarea data-rich-text> de l'administration : description complète des produits.
 *
 * Chargé à la demande par app.js, seulement sur les pages qui en contiennent.
 * Le HTML produit est de toute façon nettoyé côté serveur (App\Support\RichText).
 */
import $ from './jquery-global';
import 'summernote/dist/summernote-lite.js';
import 'summernote/dist/summernote-lite.css';
import 'summernote/dist/lang/summernote-fr-FR.js';

const TOOLBAR = [
    ['style', ['style']],
    ['font', ['bold', 'italic', 'underline', 'strikethrough', 'clear']],
    ['para', ['ul', 'ol', 'paragraph']],
    ['insert', ['link', 'hr']],
    ['view', ['undo', 'redo', 'codeview']],
];

/** Texte saisi avant l'éditeur (sans balises) : les retours à la ligne deviennent des paragraphes. */
function plainToHtml(text) {
    if (!text || /<\/?[a-z][\s\S]*>/i.test(text)) return text;
    const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    return text.split(/\n{2,}/).map((p) => `<p>${esc(p).replace(/\n/g, '<br>')}</p>`).join('');
}

function init(textarea) {
    if (textarea.dataset.richTextReady) return;
    textarea.dataset.richTextReady = '1';

    const $el = $(textarea);
    $el.val(plainToHtml($el.val()));

    $el.summernote({
        lang: 'fr-FR',
        height: Number(textarea.dataset.richTextHeight || 260),
        minHeight: 160,
        toolbar: TOOLBAR,
        styleTags: ['p', 'h2', 'h3', 'h4', 'blockquote'],
        placeholder: textarea.getAttribute('placeholder') || '',
        disableDragAndDrop: true,       // pas d'image collée en base64 dans la description
        dialogsInBody: true,            // la boîte « lien » s'affiche aussi dans les modales Alpine
        callbacks: {
            // Coller depuis Word / un site : texte brut, la mise en forme se refait avec la barre d'outils
            onPaste(e) {
                const data = (e.originalEvent || e).clipboardData;
                if (!data) return;
                e.preventDefault();
                const text = data.getData('text/plain');
                document.execCommand('insertHTML', false, plainToHtml(text).replace(/^<p>|<\/p>$/g, ''));
            },
            onImageUpload() { /* images : passer par la galerie du produit */ },
        },
    });

    // Envoi du formulaire : on s'assure que le textarea contient bien le HTML à jour
    textarea.form?.addEventListener('submit', () => {
        const html = $el.summernote('isEmpty') ? '' : $el.summernote('code');
        $el.val(html);
    });
}

document.querySelectorAll('textarea[data-rich-text]').forEach(init);
