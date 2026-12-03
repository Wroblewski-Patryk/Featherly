import assert from 'node:assert/strict';
import { test } from 'node:test';
import { navigation } from '../../resources/js/features/admin/shared/config/adminNav.config.js';
import { isAdminNavItemActive, visibleAdminNavigation } from '../../resources/js/features/admin/shared/config/adminNavMatch.js';

const menus = navigation((label, fallback) => typeof label === 'object' ? label.en : fallback);
const routes = permissions => visibleAdminNavigation(menus, permissions).flatMap(group => group.items.map(item => item.route));

test('sidebar visibility matches the existing module permissions', () => {
    assert.deepEqual(routes({ can_manage_content: true }), [
        'admin.pages.index', 'admin.posts.index', 'admin.projects.index', 'admin.publication-calendar', 'admin.media.index',
    ]);
    assert.deepEqual(routes({ can_manage_users: true }), ['admin.users.index']);
    assert.deepEqual(routes({ can_manage_settings: true }), [
        'admin.forms.index', 'admin.templates.index', 'admin.animation-presets.index', 'admin.theme.index',
        'admin.blocks.index', 'admin.languages.index', 'admin.settings.index',
    ]);
    assert.deepEqual(routes({}), []);
});

test('sidebar active matching ignores locale, query and fragment but keeps route boundaries', () => {
    for (const locale of ['en', 'pl', 'de', 'fr']) {
        assert.equal(isAdminNavItemActive(`/${locale}/admin/pages?search=example#table`, { active: '/admin/pages', exact: true }), true);
        assert.equal(isAdminNavItemActive(`/${locale}/admin/pages/2/edit`, { active: '/admin/pages' }), true);
        assert.equal(isAdminNavItemActive(`/${locale}/admin/pages-archive`, { active: '/admin/pages' }), false);
    }
});
