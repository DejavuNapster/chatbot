function (text) {
    this.scrollIntoView({ block: 'center', behavior: 'instant' });
    this.focus();

    if (['date', 'time', 'datetime-local', 'month', 'week', 'range', 'color'].includes(this.type)) {
        this.value = text;
        this.dispatchEvent(new Event('input', { bubbles: true }));
        this.dispatchEvent(new Event('change', { bubbles: true }));

        return true;
    }

    if (this.select) {
        this.select();
    } else {
        getSelection().selectAllChildren(this);
        getSelection().collapseToEnd();
    }

    return false;
}
