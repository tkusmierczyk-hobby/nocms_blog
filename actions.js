
/* Hooks called by the pages; the logo is positioned and scaled in CSS (body::before). */
function onResize() {};
function onLoad() {};

/* The return button of an entry leads to the last visited page of the list (with its labels etc.).
   It is stored per tab, under the address of the main page. */
window.addEventListener("pagehide", function() {
    if (document.querySelector(".returnBtn")) return; /* an entry, not the list */
    sessionStorage.setItem(new URL("./", location.href).href, location.href);
});
document.addEventListener("DOMContentLoaded", function() {
    var button = document.querySelector(".returnBtn");
    if (button) button.href = sessionStorage.getItem(button.href) || button.href;
});

function unfold(button) {
    /** Replaces a folded range of pages (e.g. 0-9) with the buttons it holds. */
    button.parentNode.className = "pageFold pageFoldOpen";
};
