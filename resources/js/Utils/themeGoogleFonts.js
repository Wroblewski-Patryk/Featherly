const linkId = 'theme-google-fonts';

export function syncThemeGoogleFonts(document, fonts, allowed) {
    const existing = document.getElementById(linkId)
        || document.querySelector('link[href^="https://fonts.googleapis.com/css2"]');
    if (!allowed) {
        existing?.remove();
        return;
    }
    if (!fonts) return;

    const link = existing ?? document.createElement('link');
    link.id = linkId;
    link.rel = 'stylesheet';
    const sans = fonts.sans || 'Inter';
    const serif = fonts.serif || 'Merriweather';
    const mono = fonts.mono || 'Fira Code';
    const url = `https://fonts.googleapis.com/css2?family=${encodeURIComponent(sans)}:wght@300;400;500;600;700;800&family=${encodeURIComponent(serif)}:ital,wght@0,300;0,400;0,700;0,900;1,300;1,400;1,700;1,900&family=${encodeURIComponent(mono)}:wght@300;400;500;600;700&display=swap`;
    if (link.href !== url) link.href = url;
    if (!existing) document.head.appendChild(link);
}
