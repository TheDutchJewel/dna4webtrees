"""
Simulates how much of the autosomes two relatives share at least one copy of: the coverage that
src/Dna/Estimate.php uses to recognise parent and child and to tell full siblings from other relatives of the
second degree.

Model: crossovers as a Poisson process with one per 100 cM (Haldane, no interference), the sex-averaged map
lengths of chromosomes 1 to 22 from resources/data/genetic-map-grch37.php. Without interference the spread is
somewhat too wide (Caballero et al. 2019, PLoS Genetics 15: e1007979), so the limits err on the safe side.

Check against the literature: the coverage of half siblings and of grandparent and grandchild is twice the
relatedness, whose standard deviation Hill and Weir (2011, Genetics Research 93: 47-64, table 2) give as 0.0277
and 0.0362 for the human genome. This simulation gives 0.0545 and 0.0712 (2 x 0.0277 = 0.0554, 2 x 0.0362 = 0.0724).

Run: python3 tools/coverage-simulation.py 20000
Result on 28 November 2026 (seed 20261128, 20000 pairs):
  FS mean 0.7498 sd 0.0435  p0.1 0.6083 p99.9 0.8717 max 0.9030
  HS mean 0.4997 sd 0.0545  p0.1 0.3367 p99.9 0.6675 max 0.7186
  GP mean 0.5004 sd 0.0712  p0.1 0.2916 p99.9 0.7076 max 0.7780
"""
import os
import re
import sys
import numpy as np
rng = np.random.default_rng(20261128)
HERE = os.path.dirname(os.path.abspath(__file__))
MAP = open(os.path.join(HERE, '..', 'resources', 'data', 'genetic-map-grch37.php'), encoding='utf-8').read()
L = []
for chromosome, cm in re.findall(r"'(\d+|X)' => \[\n\s+\[[^\]]*\],\n\s+\[([^\]]*)\]", MAP):
    if chromosome != 'X':
        values = [float(v) for v in cm.split(',')]
        L.append(values[-1] - values[0])
L = np.array(L)
N = int(sys.argv[1]) if len(sys.argv) > 1 else 20000

def transmission(length):
    """Origin (0/1 = grandparent) along a chromosome: points of change and the state at the start."""
    k = rng.poisson(length / 100.0)
    return np.sort(rng.uniform(0, length, k)), rng.integers(0, 2)

def ibd_length(length, a, b):
    """Intervals where two transmissions from the same parent carry the same grandparent."""
    pts = np.concatenate(([0.0], np.sort(np.concatenate((a[0], b[0]))), [length]))
    out = []
    sa, sb = a[1], b[1]
    ia = ib = 0
    for i in range(len(pts) - 1):
        mid = (pts[i] + pts[i + 1]) / 2
        ca = sa ^ (np.searchsorted(a[0], mid) % 2)
        cb = sb ^ (np.searchsorted(b[0], mid) % 2)
        if ca == cb:
            out.append((pts[i], pts[i + 1]))
    return out

def union_len(x, y):
    iv = sorted(x + y); tot = 0.0; cur = None
    for s, e in iv:
        if cur and s <= cur[1]:
            cur[1] = max(cur[1], e)
        else:
            if cur: tot += cur[1] - cur[0]
            cur = [s, e]
    if cur: tot += cur[1] - cur[0]
    return tot

def ivlen(x): return sum(e - s for s, e in x)

total = L.sum()
res = {'FS': [], 'HS': [], 'GP': []}
for _ in range(N):
    fs = hs = gp = 0.0
    for length in L:
        p1, p2 = transmission(length), transmission(length)   # father to child 1 and child 2
        m1, m2 = transmission(length), transmission(length)   # mother to child 1 and child 2
        pat, mat = ibd_length(length, p1, p2), ibd_length(length, m1, m2)
        fs += union_len(pat, mat)
        hs += ivlen(pat)
        # grandparent and grandchild: the part of what a parent passes on that comes from one grandparent (state 0)
        t = transmission(length)
        pts = np.concatenate(([0.0], t[0], [length]))
        for i in range(len(pts) - 1):
            if (t[1] ^ (i % 2)) == 0:
                gp += pts[i + 1] - pts[i]
    res['FS'].append(fs / total); res['HS'].append(hs / total); res['GP'].append(gp / total)
for k, v in res.items():
    v = np.array(v)
    print(k, 'mean %.4f sd %.4f  p0.1 %.4f p99.9 %.4f max %.4f' % (v.mean(), v.std(ddof=1), np.quantile(v, 0.001), np.quantile(v, 0.999), v.max()))
print('Length of 1-22: %.1f cM, pairs: %d' % (total, N))
