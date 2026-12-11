document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-storage-auto-upload]')) {
        return;
    }

    if (input.files?.length) {
        input.form?.requestSubmit();
    }
});
