export function isAdminNavItemActive(url, item) {
    const path = url.split(/[?#]/, 1)[0].replace(/^\/[^/]+(?=\/admin(?:\/|$))/, '');
    const targets = Array.isArray(item.active) ? item.active : [item.active];
    return targets.some((target) => target && (path === target || (!item.exact && path.startsWith(`${target}/`))));
}

export function visibleAdminNavigation(groups, permissions = {}) {
    const canAccess = (item) => item.permission == null || permissions[item.permission] === true;

    return groups.map(group => ({
        ...group,
        items: group.items.filter(canAccess),
    })).filter(group => group.items.length > 0);
}
