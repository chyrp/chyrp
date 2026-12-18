(function () {
    var dialogs = {};

    function focusForm(root) {
        var target = root.querySelector('.contact_problems, .contact_done [role="status"]') ||
                     root.querySelector('.contact_field input, .contact_field textarea, .contact_field select');
        if (target)
            target.focus();
    }

    function fill(dialog, html, page) {
        dialog.innerHTML = html;
        var field = dialog.querySelector('input[name="page"]');
        if (field)
            field.value = page;
    }

    function fail(form, large) {
        var box = form.querySelector('.contact_problems');
        if (!box) {
            box = document.createElement('div');
            box.className = 'contact_problems';
            box.tabIndex = -1;
            box.setAttribute('role', 'alert');
            form.insertBefore(box, form.querySelector('.contact_field'));
        }

        var text = document.createElement('p');
        text.textContent = (large && form.getAttribute('data-large')) || form.getAttribute('data-failed');
        box.replaceChildren(text);
        box.focus();
    }

    function isAnswer(html) {
        return (/class="contact[ "]/).test(html);
    }

    function send(event) {
        var form = event.target, dialog = event.currentTarget, button = form.querySelector('[type="submit"]');
        event.preventDefault();
        if (button.disabled)
            return;

        var data = new FormData(form);
        data.append('dialog', '1');
        button.disabled = true;
        fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', redirect: 'error' }).then(function (response) {
            if (!response.ok && response.status != 422)
                throw new Error(response.status);

            return response.text();
        }).then(function (html) {
            if (!isAnswer(html))
                throw new Error('unexpected answer');

            fill(dialog, html, data.get('page'));
            if (!dialog.querySelector('form'))
                delete dialogs[dialog.address];

            focusForm(dialog);
        }).catch(function (error) {
            button.disabled = false;
            fail(form, error.message == '413');
        });
    }

    function create(html, address) {
        var dialog = document.createElement('dialog');
        dialog.address = address;
        dialog.className = 'contact_dialog';
        dialog.setAttribute('aria-labelledby', 'contact_title');
        fill(dialog, html, location.href.split('#')[0]);
        dialog.addEventListener('submit', send);
        dialog.addEventListener('click', function (event) {
            if (event.target.closest('.contact_close'))
                dialog.close();
        });
        document.body.appendChild(dialog);
        return dialog;
    }

    function matchPage(dialog) {
        var content = document.querySelector('main, [role="main"], #content') || document.body, element = content, background = '';
        for (; element && !background; element = element.parentElement) {
            var color = getComputedStyle(element).backgroundColor;
            if (!(/^transparent$|, 0\)$|\/ 0\)$/).test(color))
                background = color;
        }

        dialog.style.backgroundColor = background;
        dialog.style.color = getComputedStyle(content).color;
    }

    function open(link, address) {
        var dialog = dialogs[address];
        matchPage(dialog);
        dialog.onclose = function () {
            if (!dialog.querySelector('form'))
                dialog.remove();

            link.focus();
        };
        dialog.showModal();
        focusForm(dialog);
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('a[data-contact]');
        if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
            !window.HTMLDialogElement || !window.fetch)
            return;

        var address = link.getAttribute('data-contact'), target = new URL(address, location.href);
        if (target.origin != location.origin || target.searchParams.get('action') != 'contact')
            return;

        var form = document.querySelector('form.contact');
        if (form && !form.closest('dialog')) {
            if (form.elements.form.value != target.searchParams.get('form'))
                return;

            event.preventDefault();
            focusForm(form);
            return;
        }

        event.preventDefault();
        if (dialogs[address])
            return open(link, address);

        if (link.getAttribute('aria-busy'))
            return;

        link.setAttribute('aria-busy', 'true');
        fetch(address, { credentials: 'same-origin', cache: 'no-store', redirect: 'error' }).then(function (response) {
            if (!response.ok)
                throw new Error(response.status);

            return response.text();
        }).then(function (html) {
            if (!isAnswer(html))
                throw new Error('unexpected answer');

            link.removeAttribute('aria-busy');
            dialogs[address] = create(html, address);
            open(link, address);
        }).catch(function () {
            link.removeAttribute('aria-busy');
            location.href = link.href;
        });
    });

    document.addEventListener('DOMContentLoaded', function () {
        var problems = document.querySelector('form.contact .contact_problems');
        if (problems)
            problems.focus();
    });
})();
