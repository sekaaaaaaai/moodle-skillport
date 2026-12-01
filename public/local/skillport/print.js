// SPDX-License-Identifier: GPL-3.0-or-later
document.addEventListener('click', event => {
    if (event.target.closest('[data-sp-print]')) {
        window.print();
    }
});
