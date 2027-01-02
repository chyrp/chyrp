// Chyrp's admin WYSIWYG editor, built on Tiptap (https://tiptap.dev).
//
// Bundled by tools/build.js into includes/lib/tiptap/editor.min.js and exposed
// as window.ChyrpEditor. No jQuery dependency.
//
// The <textarea> stays the source of truth for the form: the editor writes its
// HTML back into it on every change, and an "HTML" button swaps the two views.
// Content the editor cannot represent losslessly is never loaded into it: such
// fields open in HTML mode instead, so editing an old post can't drop markup.

import { Editor } from "@tiptap/core";
import StarterKit from "@tiptap/starter-kit";
import Image from "@tiptap/extension-image";

// Elements (and their attributes) that survive a round trip through the editor.
const SUPPORTED = {
    P: [], BR: [], HR: [], BLOCKQUOTE: [], PRE: [], LI: [], UL: [],
    OL: ["start", "type"],
    H1: [], H2: [], H3: [], H4: [], H5: [], H6: [],
    STRONG: [], B: [], EM: [], I: [], S: [], DEL: [], STRIKE: [], U: [],
    CODE: ["class"],
    A: ["href", "target", "rel"],
    IMG: ["src", "alt", "title", "width", "height"],
};

function isPlainText(html) {
    return !/<[a-z!\/][^>]*>/i.test(html);
}

// Returns a description of the first thing the editor would lose, or null.
export function unsupportedReason(html) {
    if (html.trim() === "" || isPlainText(html)) return null;
    const doc = new DOMParser().parseFromString(`<body>${html}</body>`, "text/html");
    for (const el of doc.body.querySelectorAll("*")) {
        const allowed = SUPPORTED[el.tagName];
        if (!allowed) return `<${el.tagName.toLowerCase()}>`;
        for (const attr of el.attributes) {
            if (!allowed.includes(attr.name)) return `${attr.name}="…" on <${el.tagName.toLowerCase()}>`;
            if (el.tagName === "CODE" && attr.name === "class" && !/^language-[\w-]+$/.test(attr.value))
                return `class="…" on <code>`;
        }
    }
    if (/<!--/.test(html)) return "HTML comments";
    return null;
}

function escapeHTML(text) {
    return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
}

// Plain text (e.g. a post written before the editor was enabled) → paragraphs.
function textToHTML(text) {
    return text.trim().split(/\n{2,}/)
        .map(block => `<p>${escapeHTML(block).replace(/\n/g, "<br>")}</p>`)
        .join("");
}

function el(tag, props = {}, children = []) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(props)) {
        if (key === "class") node.className = value;
        else if (key.startsWith("on")) node.addEventListener(key.slice(2), value);
        else if (value !== undefined && value !== null) node.setAttribute(key, value);
    }
    for (const child of [].concat(children)) node.append(child);
    return node;
}

const FORMATS = [
    ["paragraph", "Paragraph", e => e.chain().focus().setParagraph().run(), e => e.isActive("paragraph")],
    ["h1", "Heading 1", e => e.chain().focus().setHeading({ level: 1 }).run(), e => e.isActive("heading", { level: 1 })],
    ["h2", "Heading 2", e => e.chain().focus().setHeading({ level: 2 }).run(), e => e.isActive("heading", { level: 2 })],
    ["h3", "Heading 3", e => e.chain().focus().setHeading({ level: 3 }).run(), e => e.isActive("heading", { level: 3 })],
    ["h4", "Heading 4", e => e.chain().focus().setHeading({ level: 4 }).run(), e => e.isActive("heading", { level: 4 })],
    ["pre", "Code block", e => e.chain().focus().setCodeBlock().run(), e => e.isActive("codeBlock")],
];

// [id, label, title, run, isActive]
const BUTTONS = {
    bold: ["B", "Bold", e => e.chain().focus().toggleBold().run(), e => e.isActive("bold")],
    italic: ["I", "Italic", e => e.chain().focus().toggleItalic().run(), e => e.isActive("italic")],
    strike: ["S", "Strikethrough", e => e.chain().focus().toggleStrike().run(), e => e.isActive("strike")],
    bulletList: ["• List", "Bulleted list", e => e.chain().focus().toggleBulletList().run(), e => e.isActive("bulletList")],
    orderedList: ["1. List", "Numbered list", e => e.chain().focus().toggleOrderedList().run(), e => e.isActive("orderedList")],
    blockquote: ["“ ”", "Quote", e => e.chain().focus().toggleBlockquote().run(), e => e.isActive("blockquote")],
    rule: ["―", "Horizontal rule", e => e.chain().focus().setHorizontalRule().run(), () => false],
    undo: ["↶", "Undo", e => e.chain().focus().undo().run(), () => false],
    redo: ["↷", "Redo", e => e.chain().focus().redo().run(), () => false],
};

const TOOLBARS = {
    full: ["html", "|", "format", "|", "bold", "italic", "strike", "|", "bulletList", "orderedList", "blockquote",
           "|", "link", "image", "rule", "|", "undo", "redo"],
    mini: ["html", "|", "format", "|", "bold", "italic", "strike", "|", "bulletList", "orderedList", "link"],
};

class ChyrpEditor {
    constructor(textarea, options = {}) {
        this.textarea = textarea;
        this.options = Object.assign({ toolbar: "full", uploadUrl: null, imagesUrl: null, autofocus: false }, options);
        this.sourceMode = false;
        this.panel = null;

        this.wrapper = el("div", { class: "chyrp-editor" });
        this.toolbar = el("div", { class: "chyrp-editor-toolbar", role: "toolbar" });
        this.panelHost = el("div", { class: "chyrp-editor-panel", hidden: "" });
        this.notice = el("p", { class: "chyrp-editor-notice", hidden: "" });
        this.surface = el("div", { class: "chyrp-editor-surface" });

        textarea.parentNode.insertBefore(this.wrapper, textarea);
        this.wrapper.append(this.toolbar, this.panelHost, this.notice, this.surface, textarea);

        const initial = textarea.value;
        const reason = unsupportedReason(initial);
        const startInSource = reason !== null || (initial.trim() !== "" && isPlainText(initial));

        this.editor = new Editor({
            element: this.surface,
            extensions: [
                StarterKit.configure({
                    // Plain links, like the old editor: no forced new tab or nofollow.
                    link: { openOnClick: false, autolink: true, HTMLAttributes: { target: null, rel: null } },
                    // Don't append an empty paragraph to every post.
                    trailingNode: false,
                }),
                Image,
            ],
            content: startInSource ? "" : initial,
            autofocus: this.options.autofocus && !startInSource ? "end" : false,
            onUpdate: () => { if (!this.sourceMode) this.sync(); },
            onTransaction: () => this.refreshToolbar(),
        });

        this.buildToolbar();

        if (startInSource) {
            this.setSourceMode(true);
            this.showNotice(reason
                ? `Editing as HTML: this content uses ${reason}, which the visual editor would remove.`
                : "Editing as plain text. Switch to the visual editor to convert it to formatted paragraphs.");
        } else {
            this.setSourceMode(false);
        }
    }

    sync() {
        this.textarea.value = this.editor.isEmpty ? "" : this.editor.getHTML();
    }

    showNotice(text) {
        this.notice.textContent = text;
        this.notice.hidden = !text;
    }

    setSourceMode(on) {
        this.sourceMode = on;
        this.textarea.hidden = !on;
        this.surface.hidden = on;
        this.wrapper.classList.toggle("is-source", on);
        this.closePanel();
        this.refreshToolbar();
    }

    toggleSource() {
        if (!this.sourceMode) {
            this.sync();
            this.setSourceMode(true);
            this.showNotice("");
            this.textarea.focus();
            return;
        }
        const html = this.textarea.value;
        const reason = unsupportedReason(html);
        if (reason) {
            this.showNotice(`Can't switch to the visual editor: this content uses ${reason}, which it would remove.`);
            return;
        }
        this.editor.commands.setContent(isPlainText(html) ? textToHTML(html) : html, { emitUpdate: false });
        this.sync();
        this.setSourceMode(false);
        this.showNotice("");
        this.editor.commands.focus("end");
    }

    buildToolbar() {
        this.controls = [];
        for (const item of TOOLBARS[this.options.toolbar] || TOOLBARS.full) {
            if (item === "|") {
                this.toolbar.append(el("span", { class: "chyrp-editor-sep" }));
            } else if (item === "html") {
                const button = this.button("HTML", "Edit HTML source", () => this.toggleSource());
                button.classList.add("chyrp-editor-html");
                this.controls.push({ node: button, isActive: () => this.sourceMode, always: true });
            } else if (item === "format") {
                const select = el("select", { title: "Block format", onchange: () => {
                    const format = FORMATS.find(f => f[0] === select.value);
                    if (format) format[2](this.editor);
                } }, FORMATS.map(([value, label]) => el("option", { value }, label)));
                this.toolbar.append(select);
                this.formatSelect = select;
            } else if (item === "link") {
                const button = this.button("Link", "Link", () => this.openLinkPanel());
                this.controls.push({ node: button, isActive: () => this.editor.isActive("link") });
            } else if (item === "image") {
                if (!this.options.uploadUrl && !this.options.imagesUrl) continue;
                const button = this.button("Image", "Insert image", () => this.openImagePanel());
                this.controls.push({ node: button, isActive: () => false });
            } else if (BUTTONS[item]) {
                const [label, title, run, isActive] = BUTTONS[item];
                const button = this.button(label, title, () => run(this.editor));
                button.classList.add(`chyrp-editor-${item}`);
                this.controls.push({ node: button, isActive: () => isActive(this.editor) });
            }
        }
    }

    button(label, title, onClick) {
        const button = el("button", { type: "button", title, "aria-pressed": "false",
                                      onmousedown: e => e.preventDefault(), onclick: onClick }, label);
        this.toolbar.append(button);
        return button;
    }

    refreshToolbar() {
        if (!this.controls) return;
        for (const { node, isActive, always } of this.controls) {
            node.disabled = this.sourceMode && !always;
            node.setAttribute("aria-pressed", isActive() ? "true" : "false");
        }
        if (this.formatSelect) {
            this.formatSelect.disabled = this.sourceMode;
            const current = FORMATS.find(f => f[3](this.editor));
            this.formatSelect.value = current ? current[0] : "paragraph";
        }
    }

    openPanel(content) {
        this.closePanel();
        this.panelHost.append(...content);
        this.panelHost.hidden = false;
        this.panel = true;
    }

    closePanel() {
        this.panelHost.replaceChildren();
        this.panelHost.hidden = true;
        this.panel = null;
    }

    openLinkPanel() {
        const current = this.editor.getAttributes("link").href || "";
        const input = el("input", { type: "url", placeholder: "https://", value: current, "aria-label": "Link URL" });
        const apply = () => {
            const href = input.value.trim();
            const chain = this.editor.chain().focus().extendMarkRange("link");
            (href ? chain.setLink({ href }) : chain.unsetLink()).run();
            this.closePanel();
        };
        input.addEventListener("keydown", e => {
            if (e.key === "Enter") { e.preventDefault(); apply(); }
            if (e.key === "Escape") { e.preventDefault(); this.closePanel(); this.editor.commands.focus(); }
        });
        this.openPanel([
            el("label", {}, ["Link to ", input]),
            el("button", { type: "button", onclick: apply }, "Apply"),
            el("button", { type: "button", onclick: () => { input.value = ""; apply(); } }, "Remove"),
            el("button", { type: "button", onclick: () => { this.closePanel(); this.editor.commands.focus(); } }, "Cancel"),
        ]);
        input.focus();
    }

    openImagePanel() {
        const insert = src => {
            if (src) this.editor.chain().focus().setImage({ src }).run();
            this.closePanel();
        };
        const status = el("span", { class: "chyrp-editor-status" });
        const parts = [];

        if (this.options.uploadUrl) {
            const file = el("input", { type: "file", accept: "image/png,image/jpeg,image/gif,image/webp", "aria-label": "Upload image" });
            file.addEventListener("change", async () => {
                if (!file.files.length) return;
                status.textContent = "Uploading…";
                let data = null;
                try {
                    const body = new FormData();
                    body.append("file", file.files[0]);
                    const response = await fetch(this.options.uploadUrl, { method: "POST", body, credentials: "same-origin" });
                    data = JSON.parse(await response.text());
                    if (!data || !data.filelink) throw new Error("no file link");
                    insert(data.filelink);
                } catch (error) {
                    status.textContent = `Upload failed. ${(data && data.error) || ""}`;
                }
            });
            parts.push(el("label", {}, ["Upload ", file]));
        }

        const url = el("input", { type: "url", placeholder: "https://", "aria-label": "Image URL" });
        url.addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); insert(url.value.trim()); } });
        parts.push(el("label", {}, ["or URL ", url]),
                   el("button", { type: "button", onclick: () => insert(url.value.trim()) }, "Insert"),
                   el("button", { type: "button", onclick: () => this.closePanel() }, "Cancel"),
                   status);

        if (this.options.imagesUrl) {
            const gallery = el("div", { class: "chyrp-editor-gallery" });
            parts.push(gallery);
            fetch(this.options.imagesUrl, { credentials: "same-origin" })
                .then(r => r.text())
                .then(text => {
                    const images = JSON.parse(text) || [];
                    for (const image of images)
                        gallery.append(el("button", { type: "button", title: image.image, onclick: () => insert(image.image) },
                                          el("img", { src: image.thumb, alt: "" })));
                })
                .catch(() => {});
        }
        this.openPanel(parts);
    }

    destroy() {
        this.sync();
        this.editor.destroy();
        this.wrapper.parentNode.insertBefore(this.textarea, this.wrapper);
        this.textarea.hidden = false;
        this.wrapper.remove();
    }
}

// Attach editors to every element matching `selector` that is a <textarea>.
function attach(selector, options) {
    return Array.from(document.querySelectorAll(selector))
        .filter(node => node.tagName === "TEXTAREA" && !node.closest(".chyrp-editor"))
        .map(node => new ChyrpEditor(node, options));
}

window.ChyrpEditor = { attach, Editor: ChyrpEditor, unsupportedReason };
