"""Telefon im Agent (core/client/starter/ton/ton.js): gewählte Geräte und „Headset getrennt“ mit nachgestelltem Browser."""

import json
import shutil
import subprocess
import unittest
from pathlib import Path

TON = Path(__file__).resolve().parents[2] / 'core/client/starter/ton/ton.js'

NODE = r"""
var H = { kind: 'audiooutput', deviceId: 'h1', groupId: 'H', label: 'Headset' }, HM = { kind: 'audioinput', deviceId: 'm1', groupId: 'H', label: 'Headset' };
var B = { kind: 'audiooutput', deviceId: 'b1', groupId: 'B', label: 'Boxen' }, BM = { kind: 'audioinput', deviceId: 'm2', groupId: 'B', label: 'Webcam' };
function standard(d) { return Object.assign({}, d, { deviceId: 'default', label: 'Default - ' + d.label }); }
var da = [standard(B), B, H, HM, BM], stand = {}, wechsel = null, kanal = null, rufe = {}, geholt = [], tausch = [], protokoll = {};
function el() { return { sinkId: '', muted: false, srcObject: null, play: () => Promise.resolve(), pause() {}, setSinkId(i) { this.sinkId = i; return Promise.resolve(); } }; }
var els = { audio: el(), klingel: el() };
function spur() { return { enabled: true, readyState: 'live', stop() { this.readyState = 'ended'; }, clone: spur, getSettings: () => ({}) }; }
function strom() { var t = [spur()]; return { getAudioTracks: () => t, getTracks: () => t }; }
global.document = { getElementById: (i) => els[i] };
global.window = { addEventListener() {} };
global.location = { host: '127.0.0.1:1', pathname: '/x/', replace() {} };
global.MediaStream = function (l) { this.getAudioTracks = this.getTracks = () => l; };
global.AudioContext = function () {
  var k = () => ({ connect() {}, start() {}, stop() {}, gain: { setTargetAtTime() {} }, frequency: { setValueAtTime() {} } });
  return { state: 'running', currentTime: 0, createMediaStreamDestination: () => ({ stream: {} }), createGain: k, createOscillator: k };
};
global.EventSource = function () { kanal = this; this.close = () => {}; };
global.fetch = (was, o) => { if (was === 'stand') stand = JSON.parse(o.body);
  return Promise.resolve({ ok: true, json: () => Promise.resolve({ nummer: '202', passwort: 'x',
    geraete: { mik: 'Headset', hoer: 'Headset', kling: 'Boxen' } }) }); };
Object.defineProperty(global, 'navigator', { configurable: true, value: { mediaDevices: { addEventListener: (_n, f) => { wechsel = f; },
  enumerateDevices: () => Promise.resolve(da.slice()),
  getUserMedia: (o) => { geholt.push(o.audio.deviceId ? o.audio.deviceId.exact : 'system'); return Promise.resolve(strom()); } } } });
global.JsSIP = { URI: function () { this.toString = () => ''; }, WebSocketInterface: function () {}, UA: function () {
  this.on = (n, f) => { rufe[n] = f; }; this.start = this.stop = this.register = () => {}; this.call = () => s; this.isRegistered = this.isConnected = () => true; } };
global.setInterval = () => 0;
CODE
var warte = () => new Promise((r) => setTimeout(r, 60)), sagt = (b) =>
  kanal.onmessage({ data: JSON.stringify(b) });
var bild = () => ({
  stumm: els.audio.muted, spricht: s.connection.getSenders()[0].track.enabled, ueber: els.audio.sinkId, getrennt: !!(stand.gespraech && stand.gespraech.getrennt) });
var hoerer = {};
var sender = { track: spur(), replaceTrack(t) { this.track = t; return Promise.resolve(); } };
var s = { remote_identity: { uri: { user: '0301234567' }, display_name: 'Muster' }, connection: { getSenders: () => [sender], addEventListener() {} },
  on: (n, f) => { hoerer[n] = f; },
  answer() {}, isEnded: () => false, terminate() {}, mute() { sender.track.enabled = false; }, unmute() { sender.track.enabled = true; } };
(async function () {
  await warte();
  protokoll.start = { mik: stand.mik, hoer: stand.hoer, fehlt: stand.fehlt, ausgang: els.audio.sinkId, klingel: els.klingel.sinkId };
  rufe.newRTCSession({ originator: 'remote', session: s, request: { getHeader: () => '' } }); await warte();
  var id = stand.gespraech.id;
  geholt = []; sagt({ was: 'annehmen', gespraech: id }); await warte(); protokoll.mikrofon = geholt.slice();
  hoerer.confirmed({}); await warte(); protokoll.gespraech = bild();
  da = [standard(B), B, BM]; wechsel(); protokoll.sofort = els.audio.muted; await warte(); protokoll.ab = bild(); protokoll.ab.fehlt = stand.fehlt;
  sagt({ was: 'stumm', gespraech: id, an: true }); sagt({ was: 'stumm', gespraech: id, an: false }); await warte(); protokoll.stummknopf = bild();
  sagt({ was: 'weiter', gespraech: 'ffffffffffffffff' }); await warte(); protokoll.fremd = bild();
  geholt = []; sagt({ was: 'weiter', gespraech: id }); await warte(); protokoll.weiter = bild(); protokoll.weiterMik = geholt.slice();
  da = [standard(B), B, H, HM, BM]; wechsel(); await warte(); protokoll.wieder = bild();
  da = [standard(B), B, BM]; wechsel(); await warte(); protokoll.nochmal = bild();
  sagt({ was: 'geraete', wahl: { mik: '', hoer: 'Boxen', kling: '' } }); await warte(); protokoll.boxen = bild();
  hoerer.ended({}); await warte(); protokoll.ende = [els.audio.muted, stand.lage, els.klingel.sinkId, stand.fehlt];
  // Beim Wählen abgezogen: Auch wenn der andere danach abhebt, bleibt es still
  da = [standard(B), B, H, HM, BM]; wechsel(); sagt({ was: 'geraete', wahl: { mik: 'Headset', hoer: 'Headset', kling: '' } }); await warte();
  sagt({ was: 'waehlen', nummer: '0301234567' }); await warte();
  da = [standard(B), B, BM]; wechsel(); await warte(); protokoll.wahl = bild();
  sender.track.enabled = true; hoerer.confirmed({}); await warte(); protokoll.abgehoben = bild();
  sender.track.enabled = true; hoerer.unhold({}); protokoll.ausgehandelt = bild();
  console.log(JSON.stringify(protokoll)); process.exit(0);
})();
"""


@unittest.skipUnless(shutil.which('node'), 'node fehlt')
class TonGeraete(unittest.TestCase):
    def test_headset(self):
        r = subprocess.run(['node', '-e', NODE.replace('CODE', TON.read_text(encoding='utf-8'))], capture_output=True, text=True, timeout=30)
        self.assertEqual(r.returncode, 0, r.stderr)
        p = json.loads(r.stdout)
        laut = {'stumm': False, 'spricht': True, 'getrennt': False}
        aus = {'stumm': True, 'spricht': False, 'getrennt': True, 'ueber': 'h1'}
        self.assertEqual(p['start'], {'mik': ['Headset', 'Webcam'], 'hoer': ['Boxen', 'Headset'], 'fehlt': [], 'ausgang': 'h1', 'klingel': 'b1'})
        self.assertEqual((p['mikrofon'], p['gespraech']), (['m1'], {**laut, 'ueber': 'h1'}))
        self.assertTrue(p['sofort'], 'beim Abziehen sofort still')
        self.assertEqual(p['ab'], {**aus, 'fehlt': ['Headset']})
        self.assertEqual((p['stummknopf'], p['fremd']), (aus, aus), 'nur „Über Lautsprecher weiter“ dieses Gesprächs macht laut')
        self.assertEqual((p['weiter'], p['weiterMik']), ({**laut, 'ueber': ''}, ['system']))
        self.assertEqual(p['wieder'], {**laut, 'ueber': 'h1'}, 'wieder angesteckt: von selbst zurück')
        self.assertEqual(p['nochmal'], aus)
        self.assertEqual(p['boxen'], {**laut, 'ueber': 'b1'}, 'Boxen gewählt ist auch eine Antwort')
        self.assertEqual((p['wahl'], p['abgehoben'], p['ausgehandelt']), (aus, aus, aus), 'beim Wählen abgezogen')
        self.assertEqual(p['ende'], [False, 'bereit', '', []])


if __name__ == '__main__':
    unittest.main()
