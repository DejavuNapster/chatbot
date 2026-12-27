function (wanted) {
    const clean = (text) => text.replace(/\s+/g, ' ').trim().toLowerCase();
    const options = [...(this.options ?? [])].filter((option) => !option.disabled);
    const option =
        options.find((option) => clean(option.text) === clean(wanted)) ??
        options.find((option) => option.value === wanted) ??
        options.find((option) => clean(option.text).includes(clean(wanted)));

    if (!option) {
        return false;
    }

    this.focus();
    option.selected = true;
    this.dispatchEvent(new Event('input', { bubbles: true }));
    this.dispatchEvent(new Event('change', { bubbles: true }));

    return true;
}
