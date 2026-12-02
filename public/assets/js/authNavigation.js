export function authDestination(redirect, isAdmin) {
    if (typeof redirect === 'string' && /^\/(?![/\\])/.test(redirect) && !/^\/(login|register)(?:[/?#]|$)/.test(redirect)) {
        return redirect
    }
    return { name: isAdmin ? 'dashboard' : 'equipment' }
}
