// Fachbausteine im Editor (Rauchen, Größe und Gewicht): Vorgaben, Antworten für Bedingungen und das Zusammenfassen der früheren einzelnen Fragen.
// Nur Rechnen mit der Bausteinliste, keine Oberfläche – die zeichnet fragebogen.js. Auch unter Node testbar.
(function () {
  'use strict';
  var NIC = {art: 'freitext', titel: 'nic'};
  var FACH = {
    rauchen: {vorgabe: {frage: 'Rauchen Sie?', kurz: 'Raucher', eintrag: NIC}, werte: [['nie', 'Nein, nie'], ['frueher', 'Früher'], ['ja', 'Ja']],
      hinweis: 'Eine Karte: Nein, nie | Früher | Ja, dazu Zigaretten pro Tag und Jahre. Die Packungsjahre rechnet der Praxisserver, der Patient sieht sie nicht. Als Pflichtfrage ist nur die erste Angabe Pflicht.'},
    koerper: {vorgabe: {frage: 'Wie groß und wie schwer sind Sie?'}, werte: null,
      hinweis: 'Eine Karte mit Größe (cm) und Gewicht (kg). Den BMI mit Einstufung rechnet der Praxisserver, unter 18 Jahren ohne Einstufung.'},
    zeichnung: {vorgabe: {frage: 'Wo tut es weh?', kurz: 'Schmerzbild', bild: 'kopf', farben: ['pochend', 'drückend', 'stechend']}, werte: null,
      hinweis: 'Der Patient zeichnet mit Finger, Stift oder Maus auf das Bild. Die Zeichnung steht im ausgefüllten Fragebogen und im PDF, in der Akte nur „siehe Dokument“ mit den benutzten Farben.'},
    dokumente: {vorgabe: {frage: 'Unterlagen für Ihren Termin', namen: ['Impfpass', 'Entlassungsbericht', 'Medikamentenplan', 'Befund']}, werte: null,
      hinweis: 'Der Patient fotografiert mit dem Handy oder wählt Fotos und PDF aus, auch mehrere. Aus den Fotos eines Dokuments wird eine PDF. Nach dem Absenden stehen die Dokumente am Fragebogen: Sie sehen sie an und legen jedes als eigene PDF in die Akte. Nur mit Einladung, nicht über den festen Link.'}
  };

  /** Leere Angaben mit der Vorgabe der Art füllen (neuer Baustein, Wechsel der Art). */
  function vorgeben(b) {
    var v = FACH[b.typ] ? FACH[b.typ].vorgabe : {};
    Object.keys(v).forEach(function (f) { if (!b[f]) b[f] = JSON.parse(JSON.stringify(v[f])); });
    return b;
  }
  /** Wechsel der Art: unveränderte Vorgaben der bisherigen Art entfernen, sonst stünde z. B. „Raucher: 178 cm“ in der Akte. Die Frage bleibt, wenn die neue Art keine eigene hat. */
  function vorgabenWeg(b, neu) {
    if (b.typ === neu || !FACH[b.typ]) return;
    var v = FACH[b.typ].vorgabe;
    Object.keys(v).forEach(function (f) {
      if (!gleich(b[f], v[f]) || (f === 'frage' && !FACH[neu])) return;
      if (f === 'frage') b.frage = ''; else delete b[f];
    });
  }
  function kopie(x) { return JSON.parse(JSON.stringify(x)); }
  function gleich(a, b) { return JSON.stringify(a || null) === JSON.stringify(b || null); }
  function finden(liste, id) { return liste.filter(function (b) { return b.id === id; })[0]; }
  /** Bezieht sich ein bleibender Baustein auf eine der Kennungen (Bedingung oder Rechenfeld)? */
  function benutzt(liste, ids, raus) {
    return liste.some(function (b) {
      if (raus.indexOf(b.id) >= 0) return false;
      return [b.wenn && b.wenn.id, b.zig, b.jahre, b.groesse, b.gewicht].concat(b.felder || []).some(function (x) { return ids.indexOf(x) >= 0; });
    });
  }

  /** Engere Grenzen als üblich ([kleinste, größte], die der Baustein mindestens zulässt) gingen verloren. */
  function enger(b, min, max) {
    var z = function (x) { return x === undefined || x === null || x === '' ? NaN : parseFloat(x); };
    return z(b.min) > min || z(b.max) < max;
  }
  /** Eigene Stufen gingen verloren; die üblichen des BMI rechnet der Baustein selbst. */
  function eigeneStufen(b) {
    var ueblich = {0: 'Untergewicht', 18.5: 'Normalgewicht', 25: 'Übergewicht', 30: 'Adipositas'};
    return (b.stufen || []).some(function (s) { return b.rechnung !== 'bmi' || ueblich[s.ab] !== s.text; });
  }
  /** Vermerk in der Akte (eigener Eintrag, nicht in die Akte) muss zum gemeinsamen Baustein passen. */
  function akteAnders(b, neu) {
    return !!b.eintrag && !gleich(b.eintrag, neu.eintrag) || b.typ === 'zahl' && (b.akte === false) !== (neu.akte === false);
  }

  /** Antwort der alten Frage „Rauchen Sie?“ → Status; undefined = nicht zuzuordnen. */
  function status(frage, wert) {
    if (frage.typ === 'janein') return {ja: 'ja', nein: 'nie'}[wert];
    var t = String(((frage.optionen || [])[wert] || {}).text || '').toLowerCase();
    if (/früher|ehemals|ehemalig|aufgehört|nicht mehr/.test(t)) return 'frueher';
    if (/^\s*(nein|nie)/.test(t)) return 'nie';
    return /^\s*ja\s*$/.test(t) ? 'ja' : undefined;      // „Ja, gelegentlich“ und Ähnliches ginge verloren: dann nicht anbieten
  }

  function rauchenFassen(liste, hinweise) {
    var fertig = null;
    liste.some(function (py) {
      if (py.typ !== 'ergebnis' || py.rechnung !== 'packyears') return false;
      var zig = finden(liste, py.zig);
      var frage = zig && zig.wenn && finden(liste, zig.wenn.id);
      if (!frage || (frage.typ !== 'janein' && frage.typ !== 'auswahl') || frage.sonstiges) return false;
      var st = function (b) { return b.wenn && b.wenn.id === frage.id ? status(frage, b.wenn.wert) : undefined; };
      // Nur was sicher dazugehört: je Status ein Packungsjahre-Feld mit seinen beiden Zahlen und höchstens die Frage nach dem Aufhören
      var raus = [];
      var je = {};
      var klar = liste.every(function (b) {
        if (b.typ !== 'ergebnis' || b.rechnung !== 'packyears') return true;
        var z = finden(liste, b.zig);
        var j = finden(liste, b.jahre);
        if (!z || !j || st(z) === undefined) return true;
        if (je[st(z)] || st(j) !== st(z) || ['ja', 'frueher'].indexOf(st(z)) < 0) return false;
        je[st(z)] = true;
        raus.push(z.id, j.id, b.id);
        return !eigeneStufen(b) && !enger(z, 1, 100) && !enger(j, 1, 70);
      });
      if (!klar) return false;
      var seit = liste.filter(function (b) {
        return b.typ === 'zahl' && raus.indexOf(b.id) < 0 && st(b) === 'frueher' && /vor wie ?vielen jahren/i.test(b.frage || '') && /aufgehört|aufgegeben/i.test(b.frage || '')
          && !/zigarre|e-|elektr|dampf|vape|pfeife|shisha|alkohol/i.test(b.frage || '') && !enger(b, 1, 70);
      });
      if (seit.length === 1) raus.push(seit[0].id);
      if (raus.indexOf(py.id) < 0 || raus.indexOf(py.zig) < 0 || raus.indexOf(py.jahre) < 0 || benutzt(liste, raus, raus)) return false;
      if (frage.typ === 'auswahl' && (frage.optionen || []).some(function (o, i) { return status(frage, i) === undefined; })) return false;
      // Punkte der alten Frage (Summe) kann der neue Baustein nicht liefern
      if (liste.some(function (b) { return (b.felder || []).indexOf(frage.id) >= 0; }) || (frage.optionen || []).some(function (o) { return o.punkte; })) return false;
      var neu = {id: frage.id, typ: 'rauchen', frage: frage.frage, pflicht: !!frage.pflicht};
      ['hilfe', 'kurz', 'akte', 'eintrag', 'nur', 'wenn', 'immer_privat', 'abschnitt'].forEach(function (f) { if (frage[f] !== undefined && frage[f] !== null) neu[f] = kopie(frage[f]); });
      if (!neu.eintrag && py.eintrag) neu.eintrag = kopie(py.eintrag);
      if (!neu.kurz) neu.kurz = 'Raucher';
      var alte = raus.map(function (id) { return finden(liste, id); });
      if (alte.some(function (b) { return akteAnders(b, neu); })) return false;
      if (alte.some(function (b) { return b.pflicht; })) hinweise.push('Pflicht ist danach höchstens die Frage „Rauchen Sie?“, die Zahlen sind freiwillig.');
      if (alte.some(function (b) { return b.hilfe; })) hinweise.push('Die Hinweise unter den Fragen nach Zigaretten und Jahren entfallen.');
      fertig = liste.filter(function (b) { return raus.indexOf(b.id) < 0; }).map(function (b) {
        if (b.id === frage.id) return neu;
        if (!b.wenn || b.wenn.id !== frage.id) return b;
        var c = kopie(b);
        c.wenn = {id: frage.id, wert: status(frage, b.wenn.wert)};
        return c;
      });
      return true;
    });
    return fertig;
  }

  function koerperFassen(liste, hinweise) {
    var paare = liste.filter(function (b) { return b.typ === 'ergebnis' && b.rechnung === 'bmi'; }).map(function (b) { return [b.groesse, b.gewicht]; });
    var als = function (art) { return (liste.filter(function (b) { return b.typ === 'zahl' && b.t2med === art; })[0] || {}).id; };
    if (als('groesse') && als('gewicht')) paare.push([als('groesse'), als('gewicht')]);
    var fertig = null;
    paare.some(function (p) {
      var g = finden(liste, p[0]);
      var kg = finden(liste, p[1]);
      if (!g || !kg || g.typ !== 'zahl' || kg.typ !== 'zahl' || !gleich(g.wenn, kg.wenn) || !gleich(g.nur, kg.nur)) return false;
      var raus = [g.id, kg.id].concat(liste.filter(function (b) { return b.typ === 'ergebnis' && b.rechnung === 'bmi' && b.groesse === g.id && b.gewicht === kg.id; }).map(function (b) { return b.id; }));
      if (benutzt(liste, raus, raus)) return false;
      // Neue Kennung: Übersetzungen von „Wie groß sind Sie?“ passen nicht zur gemeinsamen Frage
      var id = 'koerper';
      for (var n = 2; finden(liste, id); n++) id = 'koerper' + n;
      var neu = vorgeben({id: id, typ: 'koerper', pflicht: !!(g.pflicht && kg.pflicht)});
      if (g.akte === false) neu.akte = false;
      ['eintrag', 'nur', 'wenn', 'immer_privat', 'abschnitt'].forEach(function (f) { if (g[f]) neu[f] = kopie(g[f]); });
      // Was der gemeinsame Baustein nicht kennt, ginge still verloren: dann nicht anbieten
      if (enger(g, 50, 250) || enger(kg, 4, 220) || !gleich(g.eintrag, kg.eintrag)) return false;
      if (raus.some(function (id) { var b = finden(liste, id); return eigeneStufen(b) || akteAnders(b, neu); })) return false;
      var hilfe = [g.hilfe && 'Größe: ' + g.hilfe, kg.hilfe && 'Gewicht: ' + kg.hilfe].filter(Boolean).join(' · ');
      if (hilfe.length > 300) return false;
      if (hilfe) neu.hilfe = hilfe;
      if (!g.pflicht !== !kg.pflicht) hinweise.push('Pflicht war nur ' + (g.pflicht ? 'die Größe' : 'das Gewicht') + '. Auf der gemeinsamen Karte gilt Pflicht für beide Angaben, deshalb sind danach beide freiwillig (im Editor änderbar).');
      var erste = Math.min(liste.indexOf(g), liste.indexOf(kg));
      fertig = [];
      liste.forEach(function (b, i) { if (i === erste) fertig.push(neu); if (raus.indexOf(b.id) < 0) fertig.push(b); });
      return true;
    });
    return fertig;
  }

  /**
   * Frühere Gruppen (Rauchen mit Packungsjahren; Größe, Gewicht, BMI) zu je einem Baustein zusammenfassen.
   * Liefert null, wenn nichts passt, sonst {bausteine: neue Liste, was: ['Rauchen', 'Größe und Gewicht'], hinweise: [was sich dabei ändert]}; die übergebene Liste bleibt unverändert.
   */
  function zusammenfassen(liste) {
    var was = [];
    var hinweise = [];
    [[rauchenFassen, 'Rauchen'], [koerperFassen, 'Größe und Gewicht']].forEach(function (x) {
      for (var neu = x[0](liste, hinweise); neu; neu = x[0](liste, hinweise)) { liste = neu; if (was.indexOf(x[1]) < 0) was.push(x[1]); }
    });
    return was.length ? {bausteine: liste, was: was, hinweise: hinweise} : null;
  }

  // ---- Editor: Abschnitte, Folgefragen, Kopieren ------------------------------------------------------------------------------
  // Ein Abschnitt beginnt mit der Frage, die das Feld „abschnitt“ trägt. Damit er beim Verschieben und Entfernen zusammenbleibt, wird die Liste
  // dafür in Abschnitte zerlegt und danach wieder zusammengesetzt (das Feld steht dann immer an der ersten Frage).

  /** @return [{name, liste}] – der erste Abschnitt hat den Namen '', wenn davor keiner beginnt. */
  function gliedern(liste) {
    var o = [];
    liste.forEach(function (b) { if (b.abschnitt || !o.length) o.push({name: b.abschnitt || '', liste: []}); o[o.length - 1].liste.push(b); });
    return o;
  }
  function verbinden(abschnitte) {
    var o = [];
    abschnitte.forEach(function (a) { a.liste.forEach(function (b, i) { if (i === 0 && a.name) b.abschnitt = a.name; else delete b.abschnitt; o.push(b); }); });
    return o;
  }
  function stelle(abschnitte, id) {
    for (var a = 0; a < abschnitte.length; a++) for (var i = 0; i < abschnitte[a].liste.length; i++) if (abschnitte[a].liste[i].id === id) return {a: abschnitte[a], nr: a, i: i};
    return null;
  }
  /** Kennungen der Frage und aller Fragen, die (auch über mehrere Stufen) an ihr hängen. */
  function familie(liste, id) {
    var o = [id];
    liste.forEach(function (b) { if (b.wenn && o.indexOf(b.wenn.id) >= 0 && o.indexOf(b.id) < 0) o.push(b.id); });
    return o;
  }
  /** Zahl der Bausteine ab Stelle i, die unmittelbar zusammengehören: die Frage und ihre direkt folgenden Folgefragen. */
  function block(liste, i) {
    var ids = familie(liste, liste[i].id), n = 1;
    while (i + n < liste.length && ids.indexOf(liste[i + n].id) >= 0) n++;
    return n;
  }
  /** Frage samt Folgefragen vor eine andere Frage (vor = Kennung) oder ans Ende des Abschnitts ende (Nummer) legen; null = geht nicht. */
  function bewegen(liste, id, vor, ende) {
    var g = gliedern(liste), von = stelle(g, id);
    if (!von || vor === id) return null;
    var teil = von.a.liste.slice(von.i, von.i + block(von.a.liste, von.i));
    if (teil.some(function (b) { return b.id === vor; })) return null;
    var ziel = vor ? null : g[ende];
    von.a.liste.splice(von.i, teil.length);
    var hin = vor ? stelle(g, vor) : null;
    if (hin) Array.prototype.splice.apply(hin.a.liste, [hin.i, 0].concat(teil)); else if (ziel) ziel.liste = ziel.liste.concat(teil); else return null;
    return verbinden(g);
  }
  function abschnittBewegen(liste, von, vor) {
    if (vor === von || vor === von + 1) return null;
    var g = gliedern(liste), a = g.splice(von, 1)[0];
    g.splice(vor > von ? vor - 1 : vor, 0, a);
    return verbinden(g);
  }
  function entfernen(liste, ids) {
    var g = gliedern(liste);
    g.forEach(function (a) { a.liste = a.liste.filter(function (b) { return ids.indexOf(b.id) < 0; }); });
    return verbinden(g);
  }
  /** Neue Bausteine hinter die Frage id und ihre Folgefragen setzen (ohne id ans Ende). */
  function einfuegen(liste, id, neue) {
    var g = gliedern(liste), s = stelle(g, id);
    if (!s) { if (!g.length) g.push({name: '', liste: []}); s = {a: g[g.length - 1], i: g[g.length - 1].liste.length}; } else s.i += block(s.a.liste, s.i);
    Array.prototype.splice.apply(s.a.liste, [s.i, 0].concat(neue));
    return verbinden(g);
  }
  function neueId(vergeben) {
    var id;
    do { id = 'b'; for (var i = 0; i < 7; i++) id += 'abcdefghijklmnopqrstuvwxyz0123456789'.charAt(Math.floor(Math.random() * 36)); } while (vergeben.indexOf(id) >= 0);
    return id;
  }
  /** Kopien mit neuen Kennungen, wo die alten schon vergeben sind; Bedingungen und Rechenfelder zeigen auf die Kopien. */
  function kopieren(liste, quelle) {
    var da = liste.map(function (b) { return b.id; }), neu = {};
    var o = quelle.map(function (b) { var c = kopie(b); c.id = da.indexOf(b.id) >= 0 ? neueId(da) : b.id; da.push(c.id); neu[b.id] = c.id; delete c.abschnitt; return c; });
    o.forEach(function (c, i) {
      if (c.wenn && neu[c.wenn.id]) c.wenn.id = neu[c.wenn.id];
      // Zeigt die Bedingung auf eine Frage, die hier fehlt (aus einem anderen Bogen), entfällt sie.
      if (c.wenn && !liste.concat(o.slice(0, i)).some(function (b) { return b.id === c.wenn.id; })) delete c.wenn;
      ['zig', 'jahre', 'groesse', 'gewicht'].forEach(function (f) { if (c[f] && neu[c[f]]) c[f] = neu[c[f]]; });
      if (Array.isArray(c.felder)) c.felder = c.felder.map(function (f) { return neu[f] || f; });
    });
    return o;
  }
  var JE_ANTWORT = ['versand', 'dokversand', 'einwilligung', 'einwilligung_sms', 'einwilligung_erinnerung', 'einwilligung_abrechnung'];
  /**
   * Antworten neu ordnen, ergänzen oder entfernen: neu = [{o: Antwort, alt: bisherige Stelle oder -1}]. Bedeutungen je Antwort, die vorbelegte Antwort und die Bedingungen
   * der Folgefragen wandern mit. Liefert die Kennungen der Fragen, deren Antwort entfallen ist.
   */
  function antwortenSetzen(liste, b, neu) {
    var nach = {}, ohne = [];
    neu.forEach(function (x, i) { if (x.alt >= 0) nach[x.alt] = i; });
    JE_ANTWORT.forEach(function (f) { if (Array.isArray(b[f])) { var alt = b[f]; b[f] = neu.map(function (x) { return x.alt >= 0 ? alt[x.alt] || '' : ''; }); } });
    if (typeof b.vorwahl === 'number') { if (nach[b.vorwahl] === undefined) delete b.vorwahl; else b.vorwahl = nach[b.vorwahl]; }
    b.optionen = neu.map(function (x) { return x.o; });
    liste.forEach(function (c) {
      if (!c.wenn || c.wenn.id !== b.id || typeof c.wenn.wert !== 'number') return;
      if (nach[c.wenn.wert] === undefined) ohne.push(c.id); else c.wenn.wert = nach[c.wenn.wert];
    });
    return ohne;
  }
  /**
   * Abschnitte vorschlagen. plan = Reihenfolge des passenden Musters [[Kennung, Abschnitt], …] (Gliederung::vorschlag): Fragen werden dann auch umsortiert,
   * solange der Bogen noch genau diese Fragen hat. Sonst nach Wortlaut und Art der Fragen, ohne die Reihenfolge zu ändern.
   */
  function abschnitteVorschlagen(liste, plan) {
    var nach = {};
    liste.forEach(function (b) { nach[b.id] = b; });
    if (plan && plan.length && plan.length === liste.length && plan.every(function (p) { return nach[p[0]]; })) {
      var da = {}, neu = plan.map(function (p) { var c = kopie(nach[p[0]]); delete c.abschnitt; if (p[1]) c.abschnitt = p[1]; return c; });
      // Eine Bedingung kann seit dem Laden geändert sein: nie eine Folgefrage vor ihre Frage stellen
      if (neu.every(function (b) { da[b.id] = 1; return !b.wenn || !b.wenn.id || !nach[b.wenn.id] || da[b.wenn.id]; })) return neu;
    }
    var art = function (b) {
      var t = (b.frage || '').toLowerCase();
      if (b.typ === 'email' || b.typ === 'telefon' || /e-mail|sms|telefon|handy|anschrift|straße|postleitzahl|wohnort|notfall/.test(t)) return 'Kontakt';
      if (/versichert|versicherung|tarif|rechnung|goä|pvs|kostenübernahme/.test(t)) return 'Versicherung und Rechnung';
      if (b.typ === 'unterschrift' || /datenschutz/.test(t)) return 'Abschluss';
      if (/beruf|arbeite|arbeit /.test(t)) return 'Beruf';
      if (b.typ === 'rauchen' || b.typ === 'koerper' || /schwanger|erkrank|operi|operation|medikament|allergi|rauche|zigarette|alkohol|groß|wiegen|gewicht|impf|beschwerde|schmerz/.test(t)) return 'Gesundheit';
      return '';
    };
    var jetzt = '';
    return liste.map(function (b, i) {
      var c = kopie(b), a = b.wenn || b.typ === 'ergebnis' ? '' : art(b);
      delete c.abschnitt;
      if (i === 0 && !a) { c.abschnitt = jetzt = 'Anlass'; } else if (a && a !== jetzt) { c.abschnitt = jetzt = a; }
      return c;
    });
  }

  /** Ja/Nein-Frage zur Abrechnung über die Verrechnungsstelle? Ohne eigene Wahl entscheidet der Wortlaut (gleich in Abrechnung::zaehlt). */
  function abrechnung(b) {
    if (b.typ !== 'janein') return false;
    var t = b.frage || '';
    return typeof b.einwilligung_abrechnung === 'boolean' ? b.einwilligung_abrechnung : /(^|[^A-Za-z0-9_ÄÖÜäöüß])PVS($|[^A-Za-z0-9_ÄÖÜäöüß])|Verrechnungsstelle/i.test(t) && /willige/i.test(t);
  }
  // ---- Fehlt der Text der Verrechnungsstelle? Gleiche Regeln wie Abrechnung::ohneText samt Hilfen (Fälle in tests/luecke.json) ----
  var PVS = /(^|[^A-Za-z0-9_ÄÖÜäöüß])PVS($|[^A-Za-z0-9_ÄÖÜäöüß])|Verrechnungsstelle/i, ERKLAERUNG = /willig|entbind|schweigepflicht|abtret|abgetreten/i;
  function wort(b) { return (b.frage || '') + ' ' + (b.text || ''); }
  function leer(t) {
    t = (t || '').replace(/\[[^\[\]]{0,160}\]/g, '').replace(/\s+/g, ' ').trim();
    if ((t.match(/\p{L}/gu) || []).length < 20) return true;
    return t.length <= 160 && (/text/i.test(t) && /eintragen|einf(ü|ue)g|einsetzen|erg(ä|ae)nz|folgt|fehlt/i.test(t)
      || /^[^\p{L}\p{N}_]*((der|den|ihr|hier|bitte) )*(einwilligungs)?text .{0,60}(PVS|Verrechnungsstelle)[^\p{L}\p{N}_]*$/iu.test(t));
  }
  /** Kennungen (als Schlüssel) von Hinweisen ohne Text, den Fragen dazu und deren Unterschriften: Patienten bekommen sie nicht. */
  function ohneText(liste) {
    var weg = {}, markiert = {};
    liste.forEach(function (b) { if (b.typ === 'info' && /Text Ihrer Verrechnungsstelle hier eintragen/i.test(wort(b).replace(/\s+/g, ' '))) weg[b.id] = markiert[b.id] = true; });
    liste.forEach(function (q, i) {
      if (!(q.typ === 'auswahl' ? Array.isArray(q.einwilligung_abrechnung) && q.einwilligung_abrechnung.indexOf('ja') >= 0 : abrechnung(q))) return;
      var n = i; while (n > 0 && liste[n - 1].typ === 'info') n--;
      var davor = liste.slice(n, i), zu = liste.filter(function (b) { return b.typ === 'info' && b.zu === q.id; }), texte = zu;
      if (!zu.length && davor.some(function (b) { return PVS.test(wort(b)); })) texte = davor.slice(davor.findIndex(function (b) { return PVS.test(wort(b)) || ERKLAERUNG.test(wort(b)); }));
      var genannt = zu.length > 0, da = texte.length
        ? texte.some(function (b) { genannt = genannt || PVS.test(wort(b)); return genannt && !leer(b.text); })
        : !/(^|[^\p{L}\p{N}_])oben($|[^\p{L}\p{N}_])/iu.test(q.frage || '') || liste.slice(0, i).some(function (b) { return b.typ === 'info' && !leer(b.text) && (PVS.test(wort(b)) || davor.indexOf(b) >= 0 && ERKLAERUNG.test(wort(b))); });
      if (da && !davor.concat(texte).some(function (b) { return markiert[b.id]; })) return;
      (texte.length ? texte : davor).forEach(function (b) { if (leer(b.text)) weg[b.id] = true; });
      weg[q.id] = true;
      liste.forEach(function (b) { if (b.typ === 'unterschrift' && b.wenn && b.wenn.id === q.id) weg[b.id] = true; });
    });
    return weg;
  }
  /** Baustein, an dem „Text fehlt“ steht: der Hinweis; gibt es keinen mehr, die Frage. */
  function luecke(b, liste) {
    var weg = ohneText(liste);
    if (!weg[b.id] || b.typ === 'unterschrift') return false;
    return b.typ === 'info' || !(function (i) { return i > 0 && liste[i - 1].typ === 'info' && weg[liste[i - 1].id]; })(liste.indexOf(b));
  }
  /** Zählt die Unterschrift als Datenschutz-Unterschrift? Gleiche Regel wie Boegen::zaehltDatenschutz. */
  function datenschutz(b) { return b.typ === 'unterschrift' && (typeof b.datenschutz === 'boolean' ? b.datenschutz : /datenschutz/i.test(b.frage || '')); }

  var FB = {FACH: FACH, vorgeben: vorgeben, vorgabenWeg: vorgabenWeg, zusammenfassen: zusammenfassen, gliedern: gliedern, verbinden: verbinden, familie: familie, bewegen: bewegen,
    abschnittBewegen: abschnittBewegen, entfernen: entfernen, einfuegen: einfuegen, neueId: neueId, kopieren: kopieren, antwortenSetzen: antwortenSetzen, abschnitteVorschlagen: abschnitteVorschlagen, datenschutz: datenschutz, abrechnung: abrechnung, luecke: luecke, ohneText: ohneText};
  if (typeof window !== 'undefined') window.FbBausteine = FB;
  if (typeof module === 'object' && module.exports) module.exports = FB;
})();
