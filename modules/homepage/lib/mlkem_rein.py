"""ML-KEM-768 (FIPS 203) in reinem Python, als Ersatz für Server, deren Bibliothek „cryptography“ es noch nicht kann
(Ubuntu 26.04 liefert Fassung 46, ML-KEM gibt es dort erst ab 47). Wird von lib/mlkem.py nur dann benutzt.

Gleiche Formate wie cryptography: geheimer Teil = 64-Byte-Seed (d || z), öffentlicher Schlüssel 1184 Byte, Chiffrat 1088 Byte,
gemeinsames Geheimnis 32 Byte. tests/test_mlkem.py vergleicht bitgenau mit der Bibliothek (wenn sie ML-KEM kann).
Nicht in konstanter Zeit (Python); der Server entkapselt nur Chiffrate zu seinen eigenen, je Einladung neuen Schlüsseln.
"""
import hashlib

Q = 3329
N = 256
K = 3            # ML-KEM-768
ETA1 = 2
ETA2 = 2
DU = 10
DV = 4


def _bitrev7(i: int) -> int:
    return int(f'{i:07b}'[::-1], 2)


ZETAS = [pow(17, _bitrev7(i), Q) for i in range(128)]
GAMMAS = [pow(17, 2 * _bitrev7(i) + 1, Q) for i in range(128)]


def _g(b: bytes) -> tuple[bytes, bytes]:
    h = hashlib.sha3_512(b).digest()
    return h[:32], h[32:]


def _h(b: bytes) -> bytes:
    return hashlib.sha3_256(b).digest()


def _j(b: bytes) -> bytes:
    return hashlib.shake_256(b).digest(32)


def _prf(eta: int, s: bytes, b: int) -> bytes:
    return hashlib.shake_256(s + bytes([b])).digest(64 * eta)


def _ntt(f: list[int]) -> list[int]:
    f = list(f)
    k = 1
    laenge = 128
    while laenge >= 2:
        for start in range(0, N, 2 * laenge):
            z = ZETAS[k]
            k += 1
            for j in range(start, start + laenge):
                t = z * f[j + laenge] % Q
                f[j + laenge] = (f[j] - t) % Q
                f[j] = (f[j] + t) % Q
        laenge //= 2
    return f


def _intt(f: list[int]) -> list[int]:
    f = list(f)
    k = 127
    laenge = 2
    while laenge <= 128:
        for start in range(0, N, 2 * laenge):
            z = ZETAS[k]
            k -= 1
            for j in range(start, start + laenge):
                t = f[j]
                f[j] = (t + f[j + laenge]) % Q
                f[j + laenge] = z * (f[j + laenge] - t) % Q
        laenge *= 2
    return [x * 3303 % Q for x in f]


def _mal(a: list[int], b: list[int]) -> list[int]:
    c = [0] * N
    for i in range(128):
        a0, a1, b0, b1 = a[2 * i], a[2 * i + 1], b[2 * i], b[2 * i + 1]
        c[2 * i] = (a0 * b0 + a1 * b1 * GAMMAS[i]) % Q
        c[2 * i + 1] = (a0 * b1 + a1 * b0) % Q
    return c


def _plus(a: list[int], b: list[int]) -> list[int]:
    return [(x + y) % Q for x, y in zip(a, b, strict=True)]


def _bits(b: bytes) -> list[int]:
    return [(byte >> i) & 1 for byte in b for i in range(8)]


def _cbd(eta: int, b: bytes) -> list[int]:
    bits = _bits(b)
    return [(sum(bits[2 * i * eta + j] for j in range(eta)) - sum(bits[2 * i * eta + eta + j] for j in range(eta))) % Q for i in range(N)]


def _sample_ntt(rho: bytes, j: int, i: int) -> list[int]:
    laenge = 840
    while True:
        b = hashlib.shake_128(rho + bytes([j, i])).digest(laenge)
        a: list[int] = []
        pos = 0
        while len(a) < N and pos + 3 <= len(b):
            d1 = b[pos] + 256 * (b[pos + 1] % 16)
            d2 = b[pos + 1] // 16 + 16 * b[pos + 2]
            if d1 < Q:
                a.append(d1)
            if d2 < Q and len(a) < N:
                a.append(d2)
            pos += 3
        if len(a) == N:
            return a
        laenge *= 2


def _encode(d: int, f: list[int]) -> bytes:
    zahl = 0
    for i, x in enumerate(f):
        zahl |= x << (d * i)
    return zahl.to_bytes(32 * d, 'little')


def _decode(d: int, b: bytes) -> list[int]:
    zahl = int.from_bytes(b, 'little')
    maske = (1 << d) - 1
    f = [(zahl >> (d * i)) & maske for i in range(N)]
    return [x % Q for x in f] if d == 12 else f


def _compress(d: int, f: list[int]) -> list[int]:
    return [((x << d) + Q // 2) // Q % (1 << d) for x in f]


def _decompress(d: int, f: list[int]) -> list[int]:
    return [(y * Q + (1 << (d - 1))) >> d for y in f]


def _matrix(rho: bytes) -> list[list[list[int]]]:
    return [[_sample_ntt(rho, j, i) for j in range(K)] for i in range(K)]


def _pke_keygen(d: bytes) -> tuple[bytes, bytes]:
    rho, sigma = _g(d + bytes([K]))
    a = _matrix(rho)
    s = [_ntt(_cbd(ETA1, _prf(ETA1, sigma, n))) for n in range(K)]
    e = [_ntt(_cbd(ETA1, _prf(ETA1, sigma, K + n))) for n in range(K)]
    t = []
    for i in range(K):
        acc = e[i]
        for j in range(K):
            acc = _plus(acc, _mal(a[i][j], s[j]))
        t.append(acc)
    ek = b''.join(_encode(12, x) for x in t) + rho
    dk = b''.join(_encode(12, x) for x in s)
    return ek, dk


def _pke_encrypt(ek: bytes, m: bytes, r: bytes) -> bytes:
    t = [_decode(12, ek[384 * i:384 * (i + 1)]) for i in range(K)]
    rho = ek[384 * K:]
    a = _matrix(rho)
    y = [_ntt(_cbd(ETA1, _prf(ETA1, r, n))) for n in range(K)]
    e1 = [_cbd(ETA2, _prf(ETA2, r, K + n)) for n in range(K)]
    e2 = _cbd(ETA2, _prf(ETA2, r, 2 * K))
    u = []
    for i in range(K):
        acc = [0] * N
        for j in range(K):
            acc = _plus(acc, _mal(a[j][i], y[j]))
        u.append(_plus(_intt(acc), e1[i]))
    mu = _decompress(1, _decode(1, m))
    acc = [0] * N
    for i in range(K):
        acc = _plus(acc, _mal(t[i], y[i]))
    v = _plus(_plus(_intt(acc), e2), mu)
    return b''.join(_encode(DU, _compress(DU, x)) for x in u) + _encode(DV, _compress(DV, v))


def _pke_decrypt(dk: bytes, c: bytes) -> bytes:
    u = [_decompress(DU, _decode(DU, c[320 * i:320 * (i + 1)])) for i in range(K)]
    v = _decompress(DV, _decode(DV, c[320 * K:]))
    s = [_decode(12, dk[384 * i:384 * (i + 1)]) for i in range(K)]
    acc = [0] * N
    for i in range(K):
        acc = _plus(acc, _mal(s[i], _ntt(u[i])))
    w = [(x - y) % Q for x, y in zip(v, _intt(acc), strict=True)]
    return _encode(1, _compress(1, w))


def oeffentlich(seed: bytes) -> bytes:
    """Öffentlicher Schlüssel (1184 Byte) aus dem Seed d || z (64 Byte)."""
    if len(seed) != 64:
        raise ValueError('Seed muss 64 Byte haben')
    return _pke_keygen(seed[:32])[0]


def kapseln(ek: bytes, m: bytes) -> tuple[bytes, bytes]:
    """(Geheimnis, Chiffrat) mit vorgegebenem Zufall m (32 Byte) – für Tests und Gegenproben."""
    if len(ek) != 1184 or len(m) != 32:
        raise ValueError('Falsche Länge')
    geheim, r = _g(m + _h(ek))
    return geheim, _pke_encrypt(ek, m, r)


def entkapseln(seed: bytes, ct: bytes) -> bytes:
    """Gemeinsames Geheimnis (32 Byte); bei verfälschtem Chiffrat das Ersatzgeheimnis nach FIPS 203 (implizite Ablehnung)."""
    if len(seed) != 64 or len(ct) != 1088:
        raise ValueError('Falsche Länge')
    d, z = seed[:32], seed[32:]
    ek, dk = _pke_keygen(d)
    m = _pke_decrypt(dk, ct)
    geheim, r = _g(m + _h(ek))
    ersatz = _j(z + ct)
    return geheim if _pke_encrypt(ek, m, r) == ct else ersatz
