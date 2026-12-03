import createDOMPurify from "dompurify";

export const STORED_HTML_POLICY_VERSION = "stored-html-v1";

const HTML_NAMESPACE = "http://www.w3.org/1999/xhtml";
const MAX_DECODE_ITERATIONS = 5;
const ALLOWED_TAGS = Object.freeze([
    "a",
    "b",
    "blockquote",
    "br",
    "code",
    "div",
    "em",
    "h1",
    "h2",
    "h3",
    "h4",
    "h5",
    "h6",
    "hr",
    "i",
    "li",
    "ol",
    "p",
    "pre",
    "s",
    "span",
    "strong",
    "sub",
    "sup",
    "u",
    "ul",
]);
const ALLOWED_ATTRIBUTES = Object.freeze(["href", "title", "target"]);
const ALLOWED_TAG_SET = new Set(ALLOWED_TAGS);
const ALLOWED_ANCHOR_ATTRIBUTE_SET = new Set(ALLOWED_ATTRIBUTES);
const PASSIVE_UNWRAP_TAG_SET = new Set([
    "article",
    "aside",
    "footer",
    "header",
    "main",
    "nav",
    "section",
]);
const ALLOWED_SCHEME_SET = new Set(["http", "https", "mailto", "tel"]);
const FORBIDDEN_CODE_POINT_PATTERN =
    /[\u0009-\u000d\u0020\u0085\u00a0\u1680\u2000-\u200a\u2028\u2029\u202a-\u202e\u202f\u205f\u2066-\u2069\u3000\ufeff]/u;
const ASCII_CONTROL_PATTERN = /[\u0000-\u001f\u007f]/g;
const MALFORMED_PERCENT_ENCODING_PATTERN = /%(?![0-9a-f]{2})/i;
const SCHEME_PATTERN = /^([a-z][a-z0-9+.-]*):/i;
const sanitizerCache = new WeakMap();

const DOMPURIFY_CONFIG = Object.freeze({
    ALLOWED_TAGS,
    // DOMPurify treats text nodes as an internal tag when KEEP_CONTENT is false.
    // Retaining #text preserves text inside approved elements without admitting
    // another HTML element.
    ADD_TAGS: Object.freeze(["#text"]),
    ALLOWED_ATTR: ALLOWED_ATTRIBUTES,
    ALLOW_DATA_ATTR: false,
    ALLOW_ARIA_ATTR: false,
    KEEP_CONTENT: false,
    NAMESPACE: HTML_NAMESPACE,
    RETURN_TRUSTED_TYPE: false,
});

const emptySanitizer = Object.freeze({
    policyVersion: STORED_HTML_POLICY_VERSION,
    sanitize: () => "",
    sanitizeFinalPass: () => "",
});

function isUsableWindow(runtimeWindow) {
    return Boolean(
        runtimeWindow &&
        typeof runtimeWindow === "object" &&
        runtimeWindow.document &&
        typeof runtimeWindow.DOMParser === "function",
    );
}

function tagNameOf(node) {
    return String(node?.localName || node?.tagName || "").toLowerCase();
}

function containsForbiddenCodePoint(value) {
    return FORBIDDEN_CODE_POINT_PATTERN.test(value);
}

function decodeHtmlEntities(value, document) {
    const decoder = document.createElement("textarea");
    decoder.innerHTML = value;
    return decoder.textContent ?? "";
}

function canonicalizeHref(value, runtimeWindow) {
    let canonical = value;
    let stable = false;

    for (let iteration = 0; iteration < MAX_DECODE_ITERATIONS; iteration += 1) {
        if (
            containsForbiddenCodePoint(canonical) ||
            MALFORMED_PERCENT_ENCODING_PATTERN.test(canonical)
        ) {
            return null;
        }

        let decoded;
        try {
            decoded = decodeURIComponent(
                decodeHtmlEntities(canonical, runtimeWindow.document),
            );
        } catch {
            return null;
        }

        if (containsForbiddenCodePoint(decoded)) {
            return null;
        }

        const normalized = decoded.replace(ASCII_CONTROL_PATTERN, "");

        if (normalized === canonical) {
            stable = true;
            break;
        }

        canonical = normalized;
    }

    if (!stable || canonical === "" || canonical.startsWith("//")) {
        return null;
    }

    const schemeMatch = canonical.match(SCHEME_PATTERN);
    const scheme = schemeMatch?.[1]?.toLowerCase();
    let parsed;

    try {
        parsed = scheme
            ? new runtimeWindow.URL(canonical)
            : new runtimeWindow.URL(canonical, "https://stored-html.invalid/");
    } catch {
        return null;
    }

    if (scheme) {
        if (
            !ALLOWED_SCHEME_SET.has(scheme) ||
            parsed.protocol !== `${scheme}:`
        ) {
            return null;
        }

        if (
            (scheme === "http" || scheme === "https") &&
            (!canonical.toLowerCase().startsWith(`${scheme}://`) ||
                canonical.slice(`${scheme}://`.length).split(/[/?#]/, 1)[0] ===
                    "" ||
                parsed.hostname === "")
        ) {
            return null;
        }
    }

    const parsedComponents = [
        parsed.username,
        parsed.password,
        parsed.hostname,
        parsed.pathname,
        parsed.search,
        parsed.hash,
    ];

    if (
        parsedComponents.some((component) =>
            containsForbiddenCodePoint(component),
        )
    ) {
        return null;
    }

    return canonical;
}

function preprocessElement(node) {
    const tagName = tagNameOf(node);

    if (!ALLOWED_TAG_SET.has(tagName) && !PASSIVE_UNWRAP_TAG_SET.has(tagName)) {
        node.remove();
        return;
    }

    [...node.childNodes].forEach((child) => {
        if (child.nodeType === 1) {
            preprocessElement(child);
        }
    });

    if (PASSIVE_UNWRAP_TAG_SET.has(tagName)) {
        node.replaceWith(...node.childNodes);
    }
}

function preprocessHtml(input, runtimeWindow) {
    const document = new runtimeWindow.DOMParser().parseFromString(
        input,
        "text/html",
    );
    if (!document?.body) {
        throw new Error("Stored HTML parser did not produce a body element.");
    }

    [...document.body.childNodes].forEach((child) => {
        if (child.nodeType === 1) {
            preprocessElement(child);
        }
    });

    return document.body.innerHTML;
}

function configureDOMPurify(runtimeWindow) {
    const purifier = createDOMPurify(runtimeWindow);
    if (!purifier?.isSupported || typeof purifier.sanitize !== "function") {
        return null;
    }

    purifier.addHook("uponSanitizeAttribute", (node, hookEvent) => {
        const tagName = tagNameOf(node);
        const attributeName = String(hookEvent.attrName || "").toLowerCase();

        if (
            tagName !== "a" ||
            !ALLOWED_ANCHOR_ATTRIBUTE_SET.has(attributeName)
        ) {
            hookEvent.keepAttr = false;
            return;
        }

        if (attributeName === "href") {
            const canonical = canonicalizeHref(
                hookEvent.attrValue,
                runtimeWindow,
            );
            if (canonical === null) {
                hookEvent.keepAttr = false;
                return;
            }

            hookEvent.attrValue = canonical;
        }

        if (
            attributeName === "target" &&
            hookEvent.attrValue !== "_self" &&
            hookEvent.attrValue !== "_blank"
        ) {
            hookEvent.keepAttr = false;
        }
    });

    purifier.addHook("afterSanitizeAttributes", (node) => {
        if (tagNameOf(node) !== "a") {
            return;
        }

        node.removeAttribute("rel");

        const target = node.getAttribute("target");
        if (target !== "_self" && target !== "_blank") {
            node.removeAttribute("target");
        }

        if (target === "_blank") {
            node.setAttribute("rel", "noopener noreferrer");
        }
    });

    return purifier;
}

export function createStoredHtmlSanitizer(runtimeWindow) {
    if (!isUsableWindow(runtimeWindow)) {
        return emptySanitizer;
    }

    const purifier = configureDOMPurify(runtimeWindow);
    if (!purifier) {
        return emptySanitizer;
    }

    const sanitizeFinalPass = (input) => {
        if (typeof input !== "string" || input.trim() === "") {
            return "";
        }

        try {
            const sanitized = purifier.sanitize(input, DOMPURIFY_CONFIG);
            return typeof sanitized === "string"
                ? sanitized
                : String(sanitized);
        } catch {
            return "";
        }
    };

    return Object.freeze({
        policyVersion: STORED_HTML_POLICY_VERSION,
        sanitize(input) {
            if (typeof input !== "string" || input.trim() === "") {
                return "";
            }

            try {
                return sanitizeFinalPass(preprocessHtml(input, runtimeWindow));
            } catch {
                return "";
            }
        },
        sanitizeFinalPass,
    });
}

function cachedSanitizer(runtimeWindow) {
    if (!isUsableWindow(runtimeWindow)) {
        return emptySanitizer;
    }

    if (!sanitizerCache.has(runtimeWindow)) {
        sanitizerCache.set(
            runtimeWindow,
            createStoredHtmlSanitizer(runtimeWindow),
        );
    }

    return sanitizerCache.get(runtimeWindow);
}

export function sanitizeHtml(input, runtimeWindow) {
    const selectedWindow =
        arguments.length > 1
            ? runtimeWindow
            : typeof window !== "undefined"
              ? window
              : undefined;

    return cachedSanitizer(selectedWindow).sanitize(input);
}
