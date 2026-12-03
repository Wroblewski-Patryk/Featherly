import assert from "node:assert/strict";
import { readFile, readdir } from "node:fs/promises";
import path from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

import { JSDOM } from "jsdom";

import {
    createStoredHtmlSanitizer,
    sanitizeHtml,
} from "../../resources/js/Utils/sanitizeHtml.js";

const repoRoot = fileURLToPath(new URL("../..", import.meta.url));
const fixturePath = path.join(
    repoRoot,
    "tests",
    "Fixtures",
    "Security",
    "stored-html-v1.json",
);
const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
const dom = new JSDOM("", { url: "https://featherly.test/" });
const sanitizer = createStoredHtmlSanitizer(dom.window);

function normalizedDom(html) {
    const document = new dom.window.DOMParser().parseFromString(
        html,
        "text/html",
    );

    const normalizeNode = (node) => {
        if (node.nodeType === dom.window.Node.TEXT_NODE) {
            return { text: node.nodeValue };
        }

        if (node.nodeType !== dom.window.Node.ELEMENT_NODE) {
            return null;
        }

        return {
            tag: node.localName,
            attributes: [...node.attributes]
                .map((attribute) => [attribute.name, attribute.value])
                .sort(([left], [right]) => left.localeCompare(right)),
            children: [...node.childNodes].map(normalizeNode).filter(Boolean),
        };
    };

    return [...document.body.childNodes].map(normalizeNode).filter(Boolean);
}

function valueAtPath(subject, fieldPath) {
    return fieldPath
        .split(".")
        .reduce(
            (value, segment) =>
                value?.[
                    Number.isNaN(Number(segment)) ? segment : Number(segment)
                ],
            subject,
        );
}

async function vueFilesUnder(directory) {
    const entries = await readdir(directory, { withFileTypes: true });
    const files = [];

    for (const entry of entries) {
        const entryPath = path.join(directory, entry.name);
        if (entry.isDirectory()) {
            files.push(...(await vueFilesUnder(entryPath)));
        } else if (entry.isFile() && entry.name.endsWith(".vue")) {
            files.push(entryPath);
        }
    }

    return files;
}

test("shared stored-html-v1 HTML fixtures match the parsed-DOM oracle", async (t) => {
    assert.equal(sanitizer.policyVersion, fixture.policy_version);

    for (const fixtureCase of fixture.html_cases) {
        await t.test(fixtureCase.id, () => {
            const actual = sanitizer.sanitize(fixtureCase.input);

            if (fixtureCase.expected_dom_html !== undefined) {
                assert.deepEqual(
                    normalizedDom(actual),
                    normalizedDom(fixtureCase.expected_dom_html),
                );
            } else {
                const parsed = new dom.window.DOMParser().parseFromString(
                    actual,
                    "text/html",
                );

                for (const text of fixtureCase.expected_dom?.text_contains ??
                    []) {
                    assert.match(parsed.body.textContent, new RegExp(text));
                }

                for (const element of fixtureCase.expected_dom
                    ?.absent_elements ?? []) {
                    assert.equal(
                        parsed.body.querySelectorAll(element).length,
                        0,
                    );
                }
            }

            assert.deepEqual(
                normalizedDom(sanitizer.sanitize(actual)),
                normalizedDom(actual),
                "sanitization must be structurally idempotent",
            );

            if (fixtureCase.client_stage === "final_dompurify_guard") {
                assert.deepEqual(
                    normalizedDom(
                        sanitizer.sanitizeFinalPass(fixtureCase.input),
                    ),
                    normalizedDom(fixtureCase.expected_dom_html),
                );
            }
        });
    }
});

test("nested and localized DynamicBlock HTML fields use the same policy", () => {
    const treeCase = fixture.tree_cases.find(
        ({ id }) => id === "nested-localized-tree",
    );
    assert.ok(treeCase);

    for (const [fieldPath, expected] of Object.entries(
        treeCase.expected_fields,
    )) {
        assert.deepEqual(
            normalizedDom(
                sanitizer.sanitize(valueAtPath(treeCase.input, fieldPath)),
            ),
            normalizedDom(expected),
            fieldPath,
        );
    }
});

test("DOM-less runtime and invalid input fail closed", () => {
    const runtimeCase = fixture.runtime_contracts.find(
        ({ id }) => id === "client-without-dom",
    );
    assert.ok(runtimeCase);

    assert.equal(
        sanitizeHtml(runtimeCase.input, undefined),
        runtimeCase.expected_html,
    );
    assert.equal(sanitizer.sanitize(null), "");
    assert.equal(sanitizer.sanitize(""), "");
});

test("all Vue HTML sinks call the canonical sanitizer", async () => {
    const resourceRoot = path.join(repoRoot, "resources", "js");
    const sinkRecords = [];

    for (const file of await vueFilesUnder(resourceRoot)) {
        const source = await readFile(file, "utf8");
        const expressions = [
            ...source.matchAll(/v-html\s*=\s*(?:"([^"]+)"|'([^']+)')/g),
        ].map((match) => match[1] ?? match[2]);

        if (expressions.length === 0) {
            continue;
        }

        assert.match(source, /import\s+\{\s*sanitizeHtml\s*\}/);
        expressions.forEach((expression) => {
            assert.match(expression, /^safeHtml\(/);
            sinkRecords.push({
                file: path.relative(repoRoot, file).replaceAll("\\", "/"),
                expression,
            });
        });
    }

    assert.deepEqual([...new Set(sinkRecords.map(({ file }) => file))].sort(), [
        "resources/js/Pages/Blog/Index.vue",
        "resources/js/features/admin/block-builder/components/DynamicBlock.vue",
    ]);
    assert.equal(sinkRecords.length, 5);
});

test("DynamicBlock recursion keeps nested, template, and shared library sinks behind the policy", async () => {
    const source = await readFile(
        path.join(
            repoRoot,
            "resources",
            "js",
            "features",
            "admin",
            "block-builder",
            "components",
            "DynamicBlock.vue",
        ),
        "utf8",
    );

    assert.match(
        source,
        /<DynamicBlock v-for="child in \(block\.children \|\| \[\]\)"/,
    );
    assert.match(source, /v-for="child in composedBlockReference\.content"/);
    assert.match(source, /v-for="child in resolvedContent\.template_content"/);
});

test("custom HTML blocks retain the server shape without a JavaScript authoring sink", async () => {
    const settingsSource = await readFile(
        path.join(
            repoRoot,
            "resources",
            "js",
            "features",
            "admin",
            "block-builder",
            "components",
            "Settings",
            "CustomCodeSettings.vue",
        ),
        "utf8",
    );
    const storeSource = await readFile(
        path.join(
            repoRoot,
            "resources",
            "js",
            "features",
            "admin",
            "block-builder",
            "store",
            "useBlockBuilderStore.js",
        ),
        "utf8",
    );

    assert.doesNotMatch(settingsSource, /modelValue\.js|Executed on mount/);
    assert.match(storeSource, /custom_code:\s*\{\s*html:.*js:\s*''\s*\}/);
    assert.match(storeSource, /type:\s*'custom_code',\s*label:\s*'Safe HTML'/);
});

test("browser evidence is self-contained and does not request a fallback favicon", async () => {
    const browserFixture = await readFile(
        path.join(repoRoot, "tests", "browser", "stored-html-v1.html"),
        "utf8",
    );

    assert.match(
        browserFixture,
        /<link\s+rel="icon"\s+href="data:image\/svg\+xml,/,
    );
    assert.doesNotMatch(browserFixture, /href="\/favicon\.ico"/);
    assert.match(browserFixture, /https:\/\/example\.com\/%09path/);
    assert.match(browserFixture, /https:\/\/example\.com\/%2509path/);
    assert.match(browserFixture, /asciiWhitespacePass/);
});
