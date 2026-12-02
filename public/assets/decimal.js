// Exact decimal previews. Oracle remains authoritative when an order is saved.
function parts(value) {
    if (!/^(0|[1-9]\d*)(\.\d+)?$/.test(String(value))) throw new Error('Enter a non-negative decimal value.');
    const [whole, fraction = ''] = String(value).split('.');
    if ((whole + fraction).length > 38) throw new Error('Use no more than 38 digits.');
    return {number: BigInt(whole + fraction), scale: fraction.length};
}
function format(number, scale) {
    let text = number.toString().padStart(scale + 1, '0');
    if (scale) text = `${text.slice(0, -scale)}.${text.slice(-scale)}`.replace(/0+$/, '').replace(/\.$/, '');
    return text;
}
export function multiply(a, b) {
    const x = parts(a), y = parts(b);
    return format(x.number * y.number, x.scale + y.scale);
}
export function add(values) {
    const parsed = values.map(value => {
        const [whole, fraction = ''] = String(value).split('.');
        return {number: BigInt(whole + fraction), scale: fraction.length};
    });
    const scale = Math.max(0, ...parsed.map(x => x.scale));
    return format(parsed.reduce((sum, x) => sum + x.number * 10n ** BigInt(scale - x.scale), 0n), scale);
}
export function decimal(value, positive = false) {
    const p = parts(value);
    if (positive && p.number === 0n) throw new Error('Quantity must be greater than zero.');
    return String(value);
}
