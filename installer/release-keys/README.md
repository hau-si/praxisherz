# Öffentliche Release-Schlüssel

Der Installer kopiert alle `*.pem` aus diesem Ordner nach `/etc/praxisherz/release-keys/`. Der Updater nimmt nur Releases an,
deren Manifest mit einem dieser Schlüssel signiert ist.

Eingetragen am 28.12.2026 (Ed25519, Fingerabdruck SHA-256 über den öffentlichen Schlüssel im DER-Format):

| Datei | Zweck | Fingerabdruck |
|---|---|---|
| `praxisherz-release-2027.pub.pem` | Hauptschlüssel | `209ddb09346a031fda3397b1c7b2aebe203ef4cfe4aeb1c1461b1b15086467ff` |
| `praxisherz-reserve-2027.pub.pem` | Reserve (bei Verlust des Hauptschlüssels) | `a10c516b0323692e34e65e3e877490bf6b6f8399e9b8d4d2b549eb81b16f92bb` |

Prüfen: `openssl pkey -pubin -in DATEI -outform DER | sha256sum`. Hier gehören nur **öffentliche** Schlüssel hin;
die privaten liegen offline beim Herausgeber (`docs/RELEASE-ABLAUF.md`).
