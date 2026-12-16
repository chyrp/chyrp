// The Theme Editor's code editor, built with CodeMirror by tools/build.js into
// modules/theme_editor/lib/codemirror/. It replaces the textarea #newcontent
// and writes its text back when the form is submitted.

import { EditorState, Prec } from "@codemirror/state";
import { Decoration, EditorView, MatchDecorator, ViewPlugin, drawSelection, highlightActiveLine,
         highlightActiveLineGutter, highlightSpecialChars, keymap, lineNumbers } from "@codemirror/view";
import { bracketMatching, indentOnInput, indentUnit, syntaxHighlighting } from "@codemirror/language";
import { defaultKeymap, history, historyKeymap, indentWithTab } from "@codemirror/commands";
import { highlightSelectionMatches, search, searchKeymap } from "@codemirror/search";
import { classHighlighter } from "@lezer/highlight";
import { css } from "@codemirror/lang-css";
import { html } from "@codemirror/lang-html";
import { javascript } from "@codemirror/lang-javascript";
import { php } from "@codemirror/lang-php";
import { yaml } from "@codemirror/lang-yaml";

const tag = Decoration.mark({ class: "cm-template-tag" });
const value = Decoration.mark({ class: "cm-template-value" });
const comment = Decoration.mark({ class: "cm-template-comment" });

// Chyrp's template tags: {# #}, {% %}, ${ } and $name.part ("$$" is a plain dollar sign).
const matcher = new MatchDecorator({
    regexp: /\{#.*?#\}|\{%.*?%\}|\$\$|\$\{.*?\}|\$[a-z_]\w*(?:\.\w+)*/gi,
    decorate(add, from, to, match) {
        if (match[0] != "$$")
            add(from, to, match[0].startsWith("{#") ? comment : match[0].startsWith("{%") ? tag : value);
    }
});

const templateTags = Prec.highest(ViewPlugin.fromClass(class {
    constructor(view) { this.decorations = matcher.createDeco(view); }
    update(update) { this.decorations = matcher.updateDeco(update, this.decorations); }
}, { decorations: plugin => plugin.decorations }));

const languages = {
    css: () => css(),
    js: () => javascript(),
    php: () => php(),
    twig: () => [html(), templateTags],
    yaml: () => yaml()
};

document.addEventListener("DOMContentLoaded", () => {
    const textarea = document.getElementById("newcontent");
    if (!textarea)
        return;

    const extension = textarea.form.elements.cur_file.value.split(".").pop();
    const view = new EditorView({
        state: EditorState.create({
            doc: textarea.value,
            extensions: [
                lineNumbers(),
                highlightActiveLineGutter(),
                highlightActiveLine(),
                highlightSpecialChars(),
                highlightSelectionMatches(),
                history(),
                drawSelection(),
                indentOnInput(),
                indentUnit.of(/^\t/m.test(textarea.value) ? "\t" : "    "),
                EditorState.tabSize.of(4),
                bracketMatching(),
                search({ top: true }),
                syntaxHighlighting(classHighlighter),
                keymap.of([...searchKeymap, ...historyKeymap, ...defaultKeymap, indentWithTab]),
                EditorView.contentAttributes.of({ "aria-labelledby": "file_name" }),
                languages[extension] ? languages[extension]() : []
            ]
        })
    });

    textarea.before(view.dom);
    textarea.hidden = true;
    textarea.form.addEventListener("submit", () => {
        textarea.value = view.state.doc.toString();
    });
});
