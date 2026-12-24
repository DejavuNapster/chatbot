import DOMPurify from 'dompurify';
import { marked } from 'marked';

/**
 * Ubah Markdown dari model menjadi HTML yang aman.
 *
 * Gambar sengaja dilarang: dokumen yang disusupi perintah bisa membuat model menulis alamat gambar
 * berisi data pribadi, dan browser akan langsung mengirimkannya ke alamat itu.
 */
export function toSafeHtml(markdown) {
    return DOMPurify.sanitize(marked.parse(markdown, { gfm: true, breaks: true }), {
        USE_PROFILES: { html: true },
        FORBID_TAGS: ['img', 'picture', 'source', 'video', 'audio', 'style', 'form', 'input', 'button'],
        FORBID_ATTR: ['style', 'background', 'poster'],
    });
}
