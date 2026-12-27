function () {
    const CONTROLS = 'a[href],button,input,select,textarea,summary,[contenteditable=""],[contenteditable=true],[role=button],[role=link],[role=menuitem],[role=textbox]';
    const NOT_FIELDS = ['hidden', 'submit', 'button', 'image', 'reset'];

    const element = this.nodeType === 1 ? this : this.parentElement;
    const target = element.closest(CONTROLS) ?? element;
    const tag = target.localName;
    const type = tag === 'input' || tag === 'button' ? target.type : '';

    const clean = (text) => (text ?? '').replace(/\s+/g, ' ').trim().slice(0, 200);
    // Tanpa isi kolom di dalamnya, misalnya semua opsi dari sebuah pilihan.
    const labelOf = (field) => {
        const label = field.labels?.[0]?.cloneNode(true);
        label?.querySelectorAll('select,textarea,button,script,style').forEach((child) => child.remove());

        return label?.textContent;
    };
    const nameOf = (field) => clean(field.getAttribute('aria-label') || labelOf(field) || field.getAttribute('placeholder') || field.getAttribute('title') || field.getAttribute('name') || field.id);

    // Kata sandi, kode sekali pakai, dan kartu hanya boleh diisi pengguna.
    const isPrivate = (field) => {
        const autocomplete = field.getAttribute('autocomplete') ?? '';
        const hints = ['name', 'id', 'placeholder', 'aria-label'].map((name) => field.getAttribute(name) ?? '').join(' ') + ' ' + (labelOf(field) ?? '');

        return (
            field.type === 'password' ||
            /\bcc-|one-time-code|(current|new)-password/.test(autocomplete) ||
            /pass(word|code|wd)|kata.?sandi|\bsandi\b|\botp\b|\bpin\b|cvv|cvc|card.?(number|no\b)|nomor.?kartu|kode.?(verifikasi|otp|keamanan)|(verification|security|auth\w*).?code|2fa/i.test(hints)
        );
    };

    const isShown = (field) => field.checkVisibility?.({ visibilityProperty: true }) ?? true;
    const form = target.form ?? target.closest('form');
    // form.elements bisa ditimpa oleh kolom bernama sama, jadi kolomnya dicari dari dokumennya.
    const fields = form ? [...document.querySelectorAll('input,select,textarea')].filter((field) => field.form === form && !NOT_FIELDS.includes(field.type) && isShown(field)) : [];
    const submits = Boolean(form) && ((tag === 'button' && type === 'submit') || (tag === 'input' && ['submit', 'image'].includes(type)));
    const setting = (name) => (submits ? target.getAttribute(`form${name}`) : null) ?? form?.getAttribute(name) ?? '';
    const action = form ? new URL(setting('action') || location.href, document.baseURI) : null;

    const texts = fields.filter((field) => field.localName !== 'select' && !['checkbox', 'radio'].includes(field.type));
    const isSearchForm = Boolean(form) && setting('method').toLowerCase() !== 'post' && action.host === location.host && texts.length === 1 && ['text', 'search'].includes(texts[0].type) && !isPrivate(texts[0]);

    const isEditable = target.isContentEditable || target.getAttribute('role') === 'textbox';
    const isText = tag === 'textarea' || isEditable || (tag === 'input' && ![...NOT_FIELDS, 'checkbox', 'radio', 'file'].includes(type));

    const kind = () => {
        if (type === 'file') return 'file';
        if (tag === 'a') return 'link';
        if (submits) return 'submit';
        if (tag === 'select') return 'choice';
        if (isText) return 'text';

        return ['checkbox', 'radio'].includes(type) ? 'toggle' : 'button';
    };

    const valueOf = (field) => {
        if (isPrivate(field)) return field.value ? '(diisi, disembunyikan)' : '(kosong)';
        if (['checkbox', 'radio'].includes(field.type)) return field.checked ? 'dipilih' : '';

        return clean(field.localName === 'select' ? field.selectedOptions[0]?.text : field.value) || '(kosong)';
    };

    const box = target.getBoundingClientRect();
    const [x, y] = [box.x + box.width / 2, box.y + box.height / 2];
    const hit = target.getRootNode().elementFromPoint?.(x, y);

    return {
        kind: kind(),
        label:
            isText || ['select', 'input'].includes(tag) && !NOT_FIELDS.includes(type)
                ? nameOf(target)
                : clean(target.getAttribute('aria-label') || target.innerText || target.value || target.getAttribute('title') || target.querySelector('img[alt]')?.alt || target.querySelector('svg title')?.textContent || target.getAttribute('name')),
        target: tag === 'a' ? target.href : (action?.href ?? null),
        isPrivate: isText && isPrivate(target),
        isSearch: isSearchForm || (!form && type === 'search'),
        hasForm: Boolean(form),
        isDisabled: Boolean(target.disabled) || target.getAttribute('aria-disabled') === 'true',
        fields: fields.slice(0, 30).map((field) => ({ name: nameOf(field) || '(tanpa nama)', value: valueOf(field) })).filter(({ value }) => value !== ''),
        isReachable: Boolean(hit) && (target.contains(hit) || hit.contains(target)),
        x,
        y,
        url: location.href,
        title: document.title,
    };
}
