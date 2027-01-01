
/* Hooks called by the pages; the logo is positioned and scaled in CSS (body::before). */
function onResize() {};
function onLoad() {};

function unfold(button) {
    /** Replaces a folded range of pages (e.g. 0-9) with the buttons it holds. */
    button.parentNode.className = "pageFold pageFoldOpen";
};
