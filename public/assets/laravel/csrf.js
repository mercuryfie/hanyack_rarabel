/*
 * Laravel CSRF bridge for the legacy (CI4) front-end.
 * CI4 ran with CSRF off; Laravel's web routes require a token on every POST.
 * This attaches the token to all same-origin non-GET requests without touching the
 * existing scripts: jQuery $.ajax, raw XMLHttpRequest, fetch(), and plain form submits.
 * Must load right after jQuery.
 */
(function () {
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta) return;
    var token = meta.getAttribute('content');
    var SAFE = /^(GET|HEAD|OPTIONS|TRACE)$/i;

    function sameOrigin(url) {
        try { return new URL(url, location.href).origin === location.origin; }
        catch (e) { return false; }
    }

    // jQuery
    if (window.jQuery) {
        jQuery.ajaxSetup({ headers: { 'X-CSRF-TOKEN': token } });
    }

    // XMLHttpRequest (herb_Edit_Do.js, burkOrder_Do.js, ckeditor-service.js).
    // jQuery also goes through here and has already set the header via ajaxSetup;
    // XHR joins duplicate headers ("tok, tok"), so only add it when nobody else did.
    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;
    var setHeader = XMLHttpRequest.prototype.setRequestHeader;
    XMLHttpRequest.prototype.open = function (method, url) {
        this.__csrf = !SAFE.test(method) && sameOrigin(url);
        this.__csrfSet = false;
        return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.setRequestHeader = function (name) {
        if (String(name).toLowerCase() === 'x-csrf-token') this.__csrfSet = true;
        return setHeader.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
        if (this.__csrf && !this.__csrfSet) {
            setHeader.call(this, 'X-CSRF-TOKEN', token);
        }
        return send.apply(this, arguments);
    };

    // fetch (prodList_Do.js, board_Notice_Do.js)
    if (window.fetch) {
        var origFetch = window.fetch;
        window.fetch = function (input, init) {
            init = init || {};
            var url = typeof input === 'string' ? input : (input && input.url);
            var method = init.method || (input && input.method) || 'GET';
            if (!SAFE.test(method) && sameOrigin(url)) {
                var headers = new Headers(init.headers || (input && input.headers) || {});
                if (!headers.has('X-CSRF-TOKEN')) headers.set('X-CSRF-TOKEN', token);
                init.headers = headers;
            }
            return origFetch.call(this, input, init);
        };
    }

    // Plain <form method="post"> submits (including form.submit() calls)
    function addToken(form) {
        if (!form || SAFE.test(form.method || 'GET') || !sameOrigin(form.action || location.href)) return;
        if (form.querySelector('input[name="_token"]')) return;
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = '_token';
        input.value = token;
        form.appendChild(input);
    }
    document.addEventListener('submit', function (e) { addToken(e.target); }, true);
    var formSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        addToken(this);
        return formSubmit.apply(this, arguments);
    };
})();
