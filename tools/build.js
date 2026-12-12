// Builds Chyrp's bundled browser libraries from npm packages.
//
//   npm ci --ignore-scripts && npm run build
//
// Output goes to includes/lib/ and is committed, so running Chyrp never needs Node.

import { build } from "esbuild";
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

await buildEditor();
