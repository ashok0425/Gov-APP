/*
 * No browser suggestions under the inputs: forms and fields say
 * autocomplete="off" (password fields "new-password", which browsers honour
 * where they ignore "off"). Fields added later (popups, bill lines) too.
 */
(function () {
    function off(root) {
        if (!root || !root.querySelectorAll) return;
        var nodes = root.matches && root.matches('form, input, textarea') ? [root] : [];
        nodes = nodes.concat(Array.prototype.slice.call(root.querySelectorAll('form, input, textarea')));
        nodes.forEach(function (el) {
            if (el.type === 'hidden' || el.type === 'checkbox' || el.type === 'radio' || el.type === 'submit' || el.type === 'button' || el.type === 'file') return;
            el.setAttribute('autocomplete', el.type === 'password' ? 'new-password' : 'off');
        });
    }

    function start() {
        off(document);
        if (window.MutationObserver) {
            new MutationObserver(function (changes) {
                changes.forEach(function (change) {
                    Array.prototype.forEach.call(change.addedNodes, function (node) {
                        if (node.nodeType === 1) off(node);
                    });
                });
            }).observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
