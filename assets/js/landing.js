(function () {
    const modal = document.getElementById('authModal');
    const menu = document.getElementById('menu');
    const burger = document.querySelector('.burger');

    function closeMenu() {
        menu.classList.remove('open');
        burger.setAttribute('aria-expanded', 'false');
    }

    function show(name) {
        modal.querySelectorAll('[data-panel]').forEach(p => p.hidden = p.dataset.panel !== name);
        modal.querySelectorAll('.tabs a').forEach(t => t.classList.toggle('on', t.dataset.auth === name));
        if (!modal.open) modal.showModal();
        closeMenu();
        modal.querySelector('[data-panel="' + name + '"] input').focus();
    }

    function hide() {
        modal.close();
        history.replaceState(null, '', location.pathname);
    }

    // Browser lama tanpa <dialog>: biarkan tautan bekerja biasa.
    if (typeof modal.showModal === 'function') {
        document.querySelectorAll('[data-auth]').forEach(a => a.addEventListener('click', e => {
            e.preventDefault();
            show(a.dataset.auth);
        }));
        modal.querySelector('.close').addEventListener('click', e => { e.preventDefault(); hide(); });
        modal.addEventListener('click', e => { if (e.target === modal) hide(); });
        modal.addEventListener('cancel', () => history.replaceState(null, '', location.pathname));

        // Halaman dibuka dengan ?auth=... (misalnya setelah password salah).
        if (modal.dataset.open) {
            modal.removeAttribute('open');
            show(modal.dataset.open);
        }
    }

    burger.addEventListener('click', () => {
        burger.setAttribute('aria-expanded', String(menu.classList.toggle('open')));
    });
    menu.querySelectorAll('a[href^="#"]').forEach(a => a.addEventListener('click', closeMenu));

    document.querySelectorAll('[data-toggle]').forEach(btn => btn.addEventListener('click', () => {
        const input = document.getElementById(btn.dataset.toggle);
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        btn.setAttribute('aria-label', reveal ? 'Sembunyikan password' : 'Tampilkan password');
    }));
})();
