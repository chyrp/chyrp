// Builds Chyrp's bundled browser libraries from npm packages.
//
//   npm ci --ignore-scripts && npm run build
//
// Output goes to includes/lib/ and is committed, so running Chyrp never needs Node.

import { build, transform } from "esbuild";
import { copyFileSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const lib = join(root, "includes", "lib");

function packageOf(path) {
    const match = path.match(/node_modules\/((?:@[^/]+\/)?[^/]+)/);
    return match && match[1];
}

// Collect the licence text of every npm package that ended up in a bundle.
function licenses(packages) {
    return [...packages].sort().map(name => {
        const dir = join(root, "node_modules", name);
        const pkg = JSON.parse(readFileSync(join(dir, "package.json"), "utf8"));
        const file = readdirSync(dir).find(f => /^licen[cs]e/i.test(f));
        const text = file ? readFileSync(join(dir, file), "utf8").trim() : `License: ${pkg.license}`;
        return `${name}@${pkg.version} (${pkg.license})\n\n${text}\n`;
    }).join("\n" + "-".repeat(72) + "\n\n");
}

async function buildEditor() {
    const out = join(lib, "tiptap");
    mkdirSync(out, { recursive: true });
    const result = await build({
        entryPoints: [join(root, "tools", "editor", "index.js")],
        outfile: join(out, "editor.min.js"),
        bundle: true,
        minify: true,
        format: "iife",
        target: "es2020",
        legalComments: "none",
        metafile: true,
        banner: { js: "/* Chyrp admin editor, built from tools/editor with Tiptap. Licences: LICENSES.txt */" },
        logLevel: "warning",
    });
    copyFileSync(join(root, "tools", "editor", "editor.css"), join(out, "editor.css"));

    const packages = new Set(Object.keys(result.metafile.inputs).map(packageOf).filter(Boolean));
    writeFileSync(join(out, "LICENSES.txt"),
        "Third-party code bundled into editor.min.js\n\n" + licenses(packages));
    console.log(`tiptap/editor.min.js: ${packages.size} packages`);
}

// modules/theme_editor/lib/codemirror/: the code editor of the Theme Editor module.
async function buildCodeEditor() {
    const out = join(root, "modules", "theme_editor", "lib", "codemirror");
    mkdirSync(out, { recursive: true });
    const result = await build({
        entryPoints: [join(root, "tools", "code-editor", "index.js")],
        outfile: join(out, "editor.min.js"),
        bundle: true,
        minify: true,
        format: "iife",
        target: "es2020",
        legalComments: "none",
        metafile: true,
        banner: { js: "/* Chyrp code editor, built from tools/code-editor with CodeMirror. Licences: LICENSES.txt */" },
        logLevel: "warning",
    });

    const packages = new Set(Object.keys(result.metafile.inputs).map(packageOf).filter(Boolean));
    writeFileSync(join(out, "LICENSES.txt"),
        "Third-party code bundled into editor.min.js\n\n" + licenses(packages));
    console.log(`codemirror/editor.min.js: ${packages.size} packages`);
}

function version(name) {
    return JSON.parse(readFileSync(join(root, "node_modules", name, "package.json"), "utf8")).version;
}

// includes/lib/jquery.js: the stock minified jQuery.
function buildJQuery() {
    copyFileSync(join(root, "node_modules", "jquery", "dist", "jquery.min.js"), join(lib, "jquery.js"));
    console.log(`jquery.js: jQuery ${version("jquery")}`);
}

// jQuery UI modules Chyrp uses, in dependency order (closure of mouse,
// draggable, droppable and sortable). Each file falls back to the global
// jQuery when no AMD loader is present, so they can simply be concatenated.
const JQUERY_UI_MODULES = ["version", "widget", "widgets/mouse", "data", "plugin", "scroll-parent",
                           "widgets/draggable", "widgets/droppable", "widgets/sortable"];

// includes/lib/plugins.js: jQuery UI subset, jQuery Migrate (muted), the
// jQuery Form plugin, then Chyrp's own plugins from tools/plugins/chyrp.js.
async function buildPlugins() {
    const read = (...parts) => readFileSync(join(root, ...parts), "utf8");
    const ui = JQUERY_UI_MODULES.map(m => read("node_modules", "jquery-ui", "ui", `${m}.js`)).join("\n");
    const uiMin = (await transform(ui, { minify: true, legalComments: "none", target: "es2015" })).code;

    const parts = [
        `/*! Built by tools/build.js. Do not edit; change the sources and run \`npm run build\`.\n` +
        ` * jQuery UI ${version("jquery-ui")} (${JQUERY_UI_MODULES.join(", ")}) | (c) OpenJS Foundation and other contributors | MIT\n` +
        ` * jQuery Migrate ${version("jquery-migrate")} | (c) OpenJS Foundation and other contributors | MIT\n` +
        ` * jQuery Form ${version("jquery-form")} | (c) M. Alsup, Kevin Morris and contributors | MIT (or LGPL-2.1+)\n` +
        ` * Chyrp plugins: tools/plugins/chyrp.js | MIT */`,
        uiMin.trim(),
        // Keep Migrate quiet in the console, as before; warnings are still
        // recorded in jQuery.migrateWarnings for debugging.
        "jQuery.migrateMute = true;",
        read("node_modules", "jquery-migrate", "dist", "jquery-migrate.min.js").trim(),
        read("node_modules", "jquery-form", "dist", "jquery.form.min.js").replace(/\/\/# sourceMappingURL=.*$/m, "").trim(),
        read("tools", "plugins", "chyrp.js"),
    ];
    writeFileSync(join(lib, "plugins.js"), parts.join("\n\n"));
    console.log(`plugins.js: jQuery UI ${version("jquery-ui")}, Migrate ${version("jquery-migrate")}, Form ${version("jquery-form")}`);
}

// themes/stardust/stylesheets/simple.css: the stock minified Simple.css, which
// Stardust builds on. Theme stylesheets load alphabetically, so it comes before
// the theme's own stardust.css.
function buildSimpleCss() {
    const css = readFileSync(join(root, "node_modules", "simpledotcss", "simple.min.css"), "utf8");
    const license = readFileSync(join(root, "node_modules", "simpledotcss", "LICENSE"), "utf8").trim();
    writeFileSync(join(root, "themes", "stardust", "stylesheets", "simple.css"),
        `/* Simple.css ${version("simpledotcss")}, https://simplecss.org\n\n${license.replaceAll("*/", "* /")}\n*/\n${css.trim()}\n`);
    console.log(`stardust/simple.css: Simple.css ${version("simpledotcss")}`);
}

// includes/lib/pico.css: Pico CSS (slate theme), which the admin builds on.
function buildPico() {
    const dir = join(root, "node_modules", "@picocss", "pico");
    const css = readFileSync(join(dir, "css", "pico.slate.min.css"), "utf8");
    const license = readFileSync(join(dir, "LICENSE.md"), "utf8").trim();
    writeFileSync(join(lib, "pico.css"),
        `/* Pico CSS ${version("@picocss/pico")} (slate), https://picocss.com\n\n${license.replaceAll("*/", "* /")}\n*/\n${css.replace(/^@charset "UTF-8";/, "").trim()}\n`);
    console.log(`pico.css: Pico ${version("@picocss/pico")}`);
}

await buildEditor();
await buildCodeEditor();
buildJQuery();
await buildPlugins();
buildSimpleCss();
buildPico();
