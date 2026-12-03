import test from 'node:test';
import assert from 'node:assert/strict';
import { commonThemeVariables, siteMode, variablesForTheme } from '../../resources/js/Utils/themeAppearance.js';

test('a dark variant never inherits light color overrides', () => {
    const globals = {
        colors: { primary: '#123456', 'primary-content': '#fff', unknown: '#fff' },
        appearance: {
            darkColors: { primary: '#caf' },
            lightComponents: { 'radius-field': 5 },
            darkComponents: { 'radius-field': 18, depth: 0, noise: 1 },
        },
    };
    assert.deepEqual(variablesForTheme(globals, 'light'), {
        '--color-primary': '#123456', '--color-primary-content': '#fff', '--radius-field': '5px',
    });
    assert.deepEqual(variablesForTheme(globals, 'dark'), {
        '--color-primary': '#caf', '--radius-field': '18px', '--depth': '0', '--noise': '1',
    });
    assert.deepEqual(variablesForTheme({ colors: { primary: '#123456' } }, 'dark'), {});
});

test('empty and invalid overrides keep daisyUI defaults', () => {
    assert.deepEqual(variablesForTheme({
        colors: { primary: '', error: 'red; display: none' },
        appearance: { lightComponents: { 'radius-field': null, 'size-field': 0, depth: 0.5, border: 2.5 } },
    }), { '--border': '2.5px' });
    assert.equal(siteMode(undefined), 'light');
    assert.equal(siteMode('system'), 'system');
    assert.equal(siteMode('moon'), 'light');
});

test('shared settings resolve to Tailwind v4 and daisyUI component tokens', () => {
    const shared = commonThemeVariables({
        fonts: { sans: 'Open Sans', mono: 'Fira Code' },
        advanced: {
            'font-sans': 'system-ui, sans-serif',
            'font-mono': 'var(--font-mono)',
            'line-height-relaxed': '1.6', 'leading-relaxed': '1.9', 'text-lg': '19px',
            spacing: '5px', 'shadow-inner': 'inset 0 2px 4px #000',
            'blur-md': '12px', 'text-3xl': '1rem; color:red',
            'radius-xl': 'calc(var(--radius) + 4px)',
        },
        borderRadius: { box: '14px', btn: '8px', badge: '2rem' },
        layout: { maxWidth: '1100px' },
    });
    assert.equal(shared['--font-sans'], '"Open Sans", system-ui, sans-serif');
    assert.equal(shared['--font-mono'], '"Fira Code", ui-monospace, monospace');
    assert.equal(shared['--leading-relaxed'], '1.9');
    assert.equal(shared['--featherly-paragraph-leading'], '1.9');
    assert.equal(shared['--text-lg'], '19px');
    assert.equal(shared['--spacing'], '5px');
    assert.equal(shared['--inset-shadow-sm'], '0 2px 4px #000');
    assert.equal(shared['--blur-md'], '12px');
    assert.equal(shared['--radius-field'], '8px');
    assert.equal(shared['--radius-box'], '14px');
    assert.equal(shared['--radius-selector'], '2rem');
    assert.equal(shared['--featherly-container-max'], '1100px');
    assert.equal(shared['--text-3xl'], undefined);
    assert.equal(shared['--radius-xl'], undefined);
});
