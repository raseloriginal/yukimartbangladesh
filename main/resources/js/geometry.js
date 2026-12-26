// Sums on the boundaries of areas, [[lat, lng], ...]. The on-screen copy of app/Support/Shape.php: change both.

/** Every side as [x, y, x, y] in metres from a corner. An area is small enough to treat as flat. */
function edges(shape, from) {
    const east = 111320 * Math.cos((from[0] * Math.PI) / 180);
    const flat = shape.map(([lat, lng]) => [(lng - from[1]) * east, (lat - from[0]) * 110574]);
    return flat.map((corner, i) => [...corner, ...flat[(i + 1) % flat.length]]);
}

/** As the server saves it: 6 decimals, and no corner on top of the one before it. */
export const clean = (shape) => shape.map((c) => c.map((n) => Number(n.toFixed(6))))
    .filter(([lat, lng], i, all) => lat !== all.at(i - 1)[0] || lng !== all.at(i - 1)[1]);

/** Square metres. */
export const metres = (shape) => Math.abs(edges(shape, shape[0]).reduce((sum, [ax, ay, bx, by]) => sum + ax * by - bx * ay, 0)) / 2;

const side = ([ax, ay, bx, by], x, y) => (bx - ax) * (y - ay) - (by - ay) * (x - ax);
const on = ([ax, ay, bx, by], x, y) => x >= Math.min(ax, bx) && x <= Math.max(ax, bx) && y >= Math.min(ay, by) && y <= Math.max(ay, by);
function meet(e, f) {
    const [a, b, c, d] = [side(f, e[0], e[1]), side(f, e[2], e[3]), side(e, f[0], f[1]), side(e, f[2], f[3])];
    return (a * b < 0 && c * d < 0) || (a === 0 && on(f, e[0], e[1])) || (b === 0 && on(f, e[2], e[3]))
        || (c === 0 && on(e, f[0], f[1])) || (d === 0 && on(e, f[2], f[3]));
}

/** Whether the line crosses or touches itself. */
export function crosses(shape) {
    if (!shape.length) return false;
    const all = edges(shape, shape[0]);
    return all.some((e, i) => all.some((f, j) => j > i + 1 && !(i === 0 && j === all.length - 1) && meet(e, f)));
}

/** The parts of a level line that are inside. */
function spans(all, y) {
    const cuts = all.filter(([, ay, , by]) => (ay > y) !== (by > y)).map(([ax, ay, bx, by]) => ax + ((y - ay) / (by - ay)) * (bx - ax)).sort((a, b) => a - b);
    return cuts.flatMap((cut, i) => (i % 2 ? [[cuts[i - 1], cut]] : []));
}

/** Whether two areas share ground. Areas side by side may differ by a hand's width along their common line. */
export function overlap(a, b) {
    if (!a.length) return false;
    const [one, two] = [edges(a, a[0]), edges(b, a[0])];
    const heights = [...one, ...two].map((e) => e[1]);
    for (const [ax, ay, bx, by] of one) {
        for (const [cx, cy, dx, dy] of two) {
            const slope = (bx - ax) * (dy - cy) - (by - ay) * (dx - cx);
            const t = ((cx - ax) * (dy - cy) - (cy - ay) * (dx - cx)) / slope;
            const u = ((cx - ax) * (by - ay) - (cy - ay) * (bx - ax)) / slope;
            if (t > 0 && t < 1 && u > 0 && u < 1) heights.push(ay + t * (by - ay));
        }
    }
    heights.sort((x, y) => x - y);
    let total = 0;
    for (let i = 1; i < heights.length; i++) {
        const high = heights[i] - heights[i - 1];
        if (high < 1e-6) continue;
        const y = heights[i - 1] + high / 2;
        const other = spans(two, y);
        for (const [from, to] of spans(one, y)) {
            for (const [start, end] of other) total += Math.max(0, Math.min(to, end) - Math.max(from, start)) * high;
        }
    }
    return total > 0.2 * one.reduce((sum, [ax, ay, bx, by]) => sum + Math.hypot(bx - ax, by - ay), 0);
}

/** Twelve corners around a place. */
export const circle = ([lat, lng], km) => Array.from({ length: 12 }, (_, i) => {
    const turn = (i * Math.PI) / 6;
    return [lat + (km * 1000 * Math.cos(turn)) / 110574, lng + (km * 1000 * Math.sin(turn)) / (111320 * Math.cos((lat * Math.PI) / 180))];
});
