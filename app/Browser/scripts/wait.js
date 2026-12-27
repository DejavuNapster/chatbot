new Promise((resolve) => {
    // Selesai kalau halamannya tidak berubah selama 350 milidetik, atau paling lama 2,5 detik.
    const finish = () => {
        observer.disconnect();
        clearTimeout(limit);
        resolve(document.readyState);
    };
    const observer = new MutationObserver(() => {
        clearTimeout(quiet);
        quiet = setTimeout(finish, 350);
    });
    const limit = setTimeout(finish, 2500);
    let quiet = setTimeout(finish, 350);
    observer.observe(document, { childList: true, subtree: true, characterData: true, attributes: true });
})
