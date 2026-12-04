export function authDestination(redirect, { isAdmin, managesEquipment }) {
    if (typeof redirect === 'string' && /^\/(?![/\\])/.test(redirect) && !/^\/(login|register)(?:[/?#]|$)/.test(redirect)) {
        return redirect
    }
    if (isAdmin) return { name: 'dashboard' }
    return { name: managesEquipment ? 'equipment' : 'account' }
}
