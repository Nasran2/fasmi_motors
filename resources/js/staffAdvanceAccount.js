export function advanceAccountDebit({gross, net, paymentDate, originalDate = '', mode = 'full', ruleStart}) {
    const eligible = Boolean(paymentDate && paymentDate >= ruleStart && (!originalDate || originalDate >= ruleStart));
    const selectedMode = eligible && mode === 'full' ? 'full' : 'net';
    return {eligible, mode: selectedMode, cents: Math.max(0, Math.round(Number(selectedMode === 'full' ? gross : net) * 100) || 0)};
}
