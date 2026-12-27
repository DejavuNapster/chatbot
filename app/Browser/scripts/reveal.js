function () {
    const element = this.nodeType === 1 ? this : this.parentElement;
    element.scrollIntoView({ block: 'center', inline: 'center', behavior: 'instant' });
    // Tab baru tidak ikut diperiksa sebelum terbuka, jadi tautannya dibuka di tab ini.
    element.closest('a[target]')?.setAttribute('target', '_self');
    (element.form ?? element.closest('form'))?.setAttribute('target', '_self');
}
