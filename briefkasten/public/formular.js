/*
 * Praxisherz-Briefkasten: Fragebogen für Patienten, eine Frage je Bildschirm.
 * Sicherheit: Hinter „#“ (erreicht nie einen Server) steht im Link ein Zufallsschlüssel. Damit und mit dem Geburtsdatum öffnet diese Seite den verschlüsselten
 * Fragebogen samt dem öffentlichen Schlüssel für die Antwort (umschlagKopf, gebSchluessel, umschlagOeffnen); der Webspace kann beides weder lesen noch austauschen. An festen Links und bei
 * früher verschickten Einladungen steht dort der Abdruck des öffentlichen Schlüssels, der dazu passen muss. Die Antworten werden hier im Browser verschlüsselt (Web Crypto: ECDH P-256 mit einem
 * Schlüssel nur für diese Sendung, HKDF-SHA-256, AES-256-GCM, Zusatzdaten = Kennung der Einladung; neue Einladungen hybrid mit
 * X25519 + ML-KEM-768, siehe verschluesseln2). Der Briefkasten sieht nur Geheimtext.
 * Alle Texte werden als Text eingefügt (nie als HTML). Kein Cookie, keine fremden Dienste.
 * Zwischenspeichern: Nur auf dem Handy des Patienten merkt der Browser die bisherigen Antworten (localStorage „ph-fb-…“), verschlüsselt mit einem
 * Schlüssel aus dem Link-Anhang und dem Geburtsdatum (merkSchluessel). Unterschriften nie; gelöscht beim Absenden, mit dem Ablauf der Einladung und
 * spätestens nach 14 Tagen, am festen Link (Anhang für alle gleich) nach einem Tag; nach fünf falschen Geburtsdaten ist das Gemerkte weg.
 * Vor dem Geburtsdatum steht überall nur „Fragebogen Ihrer Praxis“: Titel, Einleitung und Zahl der Fragen sagen, worum es geht.
 * Fester Link der Praxis (/n/<name>, ohne Einladung): zuerst „Waren Sie schon einmal bei uns?“ und die Angaben zur Person; alles geht zusammen
 * verschlüsselt an die Praxis. Ob jemand dort bekannt ist, erfährt weder diese Seite noch der Briefkasten.
 * Ausnahme Tablet der Praxis (tablet.js): Es hinterlegt für diesen Tab (sessionStorage „ph-tablet“) die Rückkehradresse und das schon
 * geprüfte Geburtsdatum; nach dem Absenden oder nach drei Minuten ohne Berührung geht es zurück zum Ruhebild.
 */
(function () {
  'use strict';
  var INFO = 'praxisherz-fragebogen-v1';
  var INFO2 = 'praxisherz-fragebogen-v2';
  var kodierer = new TextEncoder();
  var krypto = (typeof globalThis !== 'undefined' && globalThis.crypto) || (typeof window !== 'undefined' && window.crypto);

  function b64(bytes) {
    var s = '';
    var u = new Uint8Array(bytes);
    for (var i = 0; i < u.length; i++) s += String.fromCharCode(u[i]);
    return btoa(s);
  }
  function vonB64(text) {
    var s = atob(text);
    var u = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) u[i] = s.charCodeAt(i);
    return u;
  }

  /** Abdruck des öffentlichen Schlüssels: SHA-256 über SPKI, Base64url, 22 Zeichen (gleich wie im Modul). */
  async function abdruck(spkiB64) {
    var h = await krypto.subtle.digest('SHA-256', vonB64(spkiB64));
    return b64(h).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '').slice(0, 22);
  }

  /**
   * Text auf eine feste Länge bringen, damit die Größe des Geheimtexts nichts über den Inhalt sagt: Feld „fuell“ bis zur nächsten Stufe (Bytes); der
   * Praxisserver wirft es weg. Größeres als die letzte Stufe bleibt, wie es ist.
   */
  var STUFEN = [16384, 65536, 262144, 299900];
  function auffuellen(daten, stufen) {
    var o = {}, laenge, ziel;
    Object.keys(daten).forEach(function (k) { if (k !== 'fuell') o[k] = daten[k]; });
    o.fuell = '';
    laenge = kodierer.encode(JSON.stringify(o)).length;
    ziel = (stufen || STUFEN).filter(function (n) { return n >= laenge; })[0];
    if (ziel) o.fuell = new Array(ziel - laenge + 1).join('0');
    return kodierer.encode(JSON.stringify(o));
  }

  /** Strichverlauf zu den Unterschriften, die mitgehen. Würde das Paket zu groß, entfällt der Verlauf, nie die Unterschrift. */
  var STIFT_MAX = 4000, STIFT_PLATZ = 290000;
  function stiftDazu(inhalt, stift, antworten) {
    var o = {}, da = antworten || inhalt.antworten;
    Object.keys(stift).forEach(function (n) {
      var v = stift[n];
      if (v && da[n] && v.n) o[n] = {art: v.art, breite: v.breite, hoehe: v.hoehe, gekuerzt: v.gekuerzt, striche: v.striche};
    });
    if (!Object.keys(o).length) return;
    inhalt.stift = o;
    if (kodierer.encode(JSON.stringify(inhalt)).length > STIFT_PLATZ) delete inhalt.stift;
  }
  /**
   * Einen Punkt an den Verlauf v (null = neu) hängen: [ms, x, y, Druck], x und y in Zehntel-Bildpunkten; neu = Beginn eines Strichs. Auch für daten.js.
   * mass = um so viel wurde das Geschriebene seit dem ersten Punkt gezogen (Tablet gedreht): Der Verlauf bleibt im Maßstab des ersten Punkts.
   */
  function stiftPunkt(v, c, e, neu, mass) {
    var r = c.getBoundingClientRect(), m = mass || 1, jetzt = Math.round(e.timeStamp);
    if (!v) v = {art: /^(touch|pen|mouse)$/.test(e.pointerType) ? e.pointerType : 'mouse', breite: 0, hoehe: 0, gekuerzt: false, striche: [], ab: jetzt, n: 0};
    if (v.n >= STIFT_MAX) { v.gekuerzt = true; return v; }
    v.breite = Math.max(v.breite, Math.round(r.width / m)); v.hoehe = Math.max(v.hoehe, Math.round(r.height / m));
    if (neu) v.striche.push([]);
    var w = [Math.max(0, jetzt - v.ab), Math.round((e.clientX - r.left) / m * 10), Math.round((e.clientY - r.top) / m * 10)];
    if (e.pointerType === 'pen') w.push(Math.round(Math.max(0, Math.min(1, e.pressure || 0)) * 1000));
    v.striche[v.striche.length - 1].push(w); v.n++;
    return v;
  }
  /** Alle Zwischenpunkte einer Bewegung, soweit der Browser sie nennt. */
  function stiftFein(e) { var f = e.getCoalescedEvents ? e.getCoalescedEvents() : []; return f.length ? f : [e]; }

  // ---- Verschlüsselter Fragebogen (Gegenstück: Umschlag.php im Modul) ---------------------------------------------------------
  // Paket {v: 2, kopf: {iv, ct}, iv, ct}: Der Kopf geht mit dem Zufallsschlüssel aus dem Link auf und sagt, ob für den Rest auch das Geburtsdatum nötig ist.
  var UMSCHLAG = 'praxisherz-fragebogen-umschlag-v2', UMSCHLAG_KOPF = 'praxisherz-fragebogen-umschlag-kopf-v2';
  function anhangRoh(anhang) {
    var roh = vonB64(anhang.replace(/-/g, '+').replace(/_/g, '/') + '==');
    if (roh.length !== 16) throw new Error('Schlüssel unvollständig.');
    return roh;
  }
  function aneinander(x, y) { var u = new Uint8Array(x.length + y.length); u.set(x); u.set(y, x.length); return u; }
  /**
   * Bewusst langsame Ableitung aus dem Geburtsdatum (JJJJ-MM-TT); Salz = Zufallsschlüssel und Kennung, damit nur jemand mit dem Link überhaupt probieren kann.
   * @return Promise<Uint8Array> 32 Byte
   */
  async function gebSchluessel(anhang, id, geb, runden) {
    var roh = await krypto.subtle.importKey('raw', kodierer.encode(geb), 'PBKDF2', false, ['deriveBits']);
    return new Uint8Array(await krypto.subtle.deriveBits({name: 'PBKDF2', hash: 'SHA-256', salt: aneinander(anhangRoh(anhang), kodierer.encode(id)), iterations: runden}, roh, 256));
  }
  async function umschlagTeil(teil, info, anhang, id, vomDatum) {
    var roh = await krypto.subtle.importKey('raw', vomDatum ? aneinander(anhangRoh(anhang), vomDatum) : anhangRoh(anhang), 'HKDF', false, ['deriveKey']);
    var schluessel = await krypto.subtle.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: kodierer.encode(id), info: kodierer.encode(info)}, roh, {name: 'AES-GCM', length: 256}, false, ['decrypt']);
    return JSON.parse(new TextDecoder().decode(await krypto.subtle.decrypt({name: 'AES-GCM', iv: vonB64(teil.iv), additionalData: kodierer.encode(info + '|' + id)}, schluessel, vonB64(teil.ct))));
  }
  /** Kopf → {sprachen, telefon, runden}; runden > 0 = zum Öffnen ist das Geburtsdatum nötig. Wirft bei falschem Link oder verändertem Paket. */
  async function umschlagKopf(paket, anhang, id) {
    if (!paket || paket.v !== 2 || !paket.kopf) throw new Error('Unbekanntes Format.');
    var d = await umschlagTeil(paket.kopf, UMSCHLAG_KOPF, anhang, id, null), runden = d.runden === undefined ? 0 : d.runden;
    if (runden !== 0 && !(runden >= 100000 && runden <= 1000000)) throw new Error('Unbekanntes Format.');
    return {sprachen: Array.isArray(d.sprachen) ? d.sprachen : [], telefon: typeof d.telefon === 'string' ? d.telefon : '', runden: runden};
  }
  /** → {titel, bogen, schluessel}; vomDatum = gebSchluessel() oder null (ohne Sperre). Wirft bei falschem Geburtsdatum, falschem Link, fremder Kennung oder verändertem Paket. */
  async function umschlagOeffnen(paket, anhang, id, vomDatum) {
    if (!paket || paket.v !== 2) throw new Error('Unbekanntes Format.');
    var d = await umschlagTeil(paket, UMSCHLAG, anhang, id, vomDatum || null);
    return {titel: d.titel, bogen: d.bogen, schluessel: d.schluessel};
  }

  function pq() {
    var p = (typeof globalThis !== 'undefined' && globalThis.PraxisherzPQ) || null;
    if (!p) throw new Error('Das Sicherheitsmodul (pq.js) wurde nicht geladen.');
    return p;
  }

  /**
   * Fassung 2 (nachquantensicher, hybrid): Der Schlüssel der Einladung ist „PHQ1“ + X25519 (32 Byte) + ML-KEM-768 (1184 Byte).
   * Beide Geheimnisse (ML-KEM zuerst, dann X25519) gehen zusammen in HKDF-SHA-256 (Salz = epk + kem, Info = INFO2); wer eines der beiden
   * Verfahren knackt, kommt trotzdem nicht an den Schlüssel. Liefert {v:2, epk (32), kem (1088), iv, ct}.
   */
  async function verschluesseln2(daten, schluessel, id, stufen) {
    var s = krypto.subtle;
    var P = pq();
    var xPraxis = schluessel.slice(4, 36);
    var ek = schluessel.slice(36);
    var k = P.mlkemVerkapseln(ek);                       // {cipherText, sharedSecret}
    var paar = P.x25519Paar();
    var xGeheim = P.x25519Geheim(paar.sk, xPraxis);
    var ikm = new Uint8Array(64);
    ikm.set(k.sharedSecret, 0);
    ikm.set(xGeheim, 32);
    var salz = new Uint8Array(32 + k.cipherText.length);
    salz.set(paar.pk, 0);
    salz.set(k.cipherText, 32);
    var hk = await s.importKey('raw', ikm, 'HKDF', false, ['deriveKey']);
    var aes = await s.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: salz, info: kodierer.encode(INFO2)}, hk, {name: 'AES-GCM', length: 256}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(INFO2 + '|' + id)}, aes, auffuellen(daten, stufen));
    ikm.fill(0); xGeheim.fill(0); paar.sk.fill(0);
    return {v: 2, epk: b64(paar.pk), kem: b64(k.cipherText), iv: b64(iv), ct: b64(ct)};
  }

  /** Antworten verschlüsseln (auf feste Länge aufgefüllt, stufen wie bei auffuellen): Fassung 2 bei einem Schlüssel „PHQ1…“, sonst Fassung 1 {v:1, epk, iv, ct} (ct mit 16 Byte GCM-Etikett am Ende). */
  async function verschluesseln(daten, spkiB64, id, stufen) {
    var roh = vonB64(spkiB64);
    if (roh.length === 1220 && roh[0] === 0x50 && roh[1] === 0x48 && roh[2] === 0x51 && roh[3] === 0x31) return verschluesseln2(daten, roh, id, stufen);
    var s = krypto.subtle;
    var praxis = await s.importKey('spki', vonB64(spkiB64), {name: 'ECDH', namedCurve: 'P-256'}, false, []);
    var eigen = await s.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
    var bits = await s.deriveBits({name: 'ECDH', public: praxis}, eigen.privateKey, 256);
    var epk = new Uint8Array(await s.exportKey('raw', eigen.publicKey));
    var hk = await s.importKey('raw', bits, 'HKDF', false, ['deriveKey']);
    var aes = await s.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: epk, info: kodierer.encode(INFO)}, hk, {name: 'AES-GCM', length: 256}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(INFO + '|' + id)}, aes, auffuellen(daten, stufen));
    return {v: 1, epk: b64(epk), iv: b64(iv), ct: b64(ct)};
  }

  function nullBits(h, bits) {
    var voll = Math.floor(bits / 8);
    for (var i = 0; i < voll; i++) if (h[i] !== 0) return false;
    var rest = bits % 8;
    return rest === 0 || (h[voll] >> (8 - rest)) === 0;
  }

  /** Rechenaufgabe gegen massenhaftes Absenden: kleinste Zahl, für die SHA-256(Ticket:Zahl) mit „bits“ Null-Bits beginnt. */
  async function rechnen(ticket, bits) {
    for (var n = 0; n < 50000000; n++) {
      var h = new Uint8Array(await krypto.subtle.digest('SHA-256', kodierer.encode(ticket + ':' + n)));
      if (nullBits(h, bits)) return String(n);
    }
    throw new Error('Rechenaufgabe');
  }


  // ---- Sprachen: Bedienwörter (Fragetexte kommen aus den Sprachfassungen der Praxis) --------------------------------------
  var SPRACHEN = {de: 'Deutsch', en: 'English', tr: 'Türkçe', ar: 'العربية', ru: 'Русский', uk: 'Українська', pl: 'Polski', ro: 'Română', fr: 'Français', it: 'Italiano', es: 'Español'};
  var WOERTER = {
    de: {weiter: 'Weiter', zurueck: 'Zurück', beginnen: 'Beginnen', ueberspringen: 'Überspringen', absenden: 'Verschlüsselt absenden', ja: 'Ja', nein: 'Nein',
      geb: 'Zur Sicherheit: Ihr Geburtsdatum', geb_fehlt: 'Bitte Ihr Geburtsdatum eingeben.', schloss: 'Ihre Angaben werden auf diesem Gerät verschlüsselt. Nur Ihre Praxis kann sie lesen.',
      frage: 'Frage {n} von {m}', hinweis: 'Hinweis', fragen: '{n} Fragen', bis_zu: 'Bis zu {n} Fragen', gueltig: 'gültig bis {d}', pruefen: 'Bitte prüfen Sie Ihre Angaben', fast: 'Fast fertig',
      sendet: 'Wird verschlüsselt und gesendet …', gesendet: 'Gesendet', bw_frage: 'Wie zufrieden sind Sie mit uns?', bw_text: 'Die Bewertung ist anonym und dauert etwa eine Minute.', bw_knopf: 'Praxis anonym bewerten', danke: 'Vielen Dank!', danke_text: 'Ihre Angaben sind verschlüsselt bei Ihrer Praxis angekommen. Sie können dieses Fenster jetzt schließen.',
      unterschrift: 'Unterschrift', neu_unterschreiben: 'Neu unterschreiben', unterschrieben: 'unterschrieben', pflicht: 'Bitte beantworten Sie diese Frage.', zahl: 'Bitte eine Zahl eingeben.',
      klein: 'Die Zahl ist zu klein (mindestens {n}).', gross: 'Die Zahl ist zu groß (höchstens {n}).', datum: 'Bitte ein Datum wählen.', lang: 'Der Text ist zu lang.',
      telefon: 'Bitte eine Telefonnummer eingeben (nur Ziffern, +, Leerzeichen).', email: 'Bitte eine gültige E-Mail-Adresse eingeben.', einleitung: 'Bitte beantworten Sie die folgenden Fragen. Sie können jederzeit zurückgehen.',
      fehlgeschlagen: 'Senden fehlgeschlagen. Bitte erneut versuchen.', sprache: 'Sprache', sonstiges: 'Sonstiges', sonstiges_fehlt: 'Bitte schreiben Sie kurz, was zutrifft.'},
    en: {weiter: 'Next', zurueck: 'Back', beginnen: 'Start', ueberspringen: 'Skip', absenden: 'Send encrypted', ja: 'Yes', nein: 'No',
      geb: 'For your security: your date of birth', geb_fehlt: 'Please enter your date of birth.', schloss: 'Your answers are encrypted on this device. Only your practice can read them.',
      frage: 'Question {n} of {m}', hinweis: 'Note', fragen: '{n} questions', bis_zu: 'Up to {n} questions', gueltig: 'valid until {d}', pruefen: 'Please check your answers', fast: 'Almost done',
      sendet: 'Encrypting and sending …', gesendet: 'Sent', bw_frage: 'How satisfied are you with us?', bw_text: 'The survey is anonymous, takes about a minute and is in German.', bw_knopf: 'Rate the practice anonymously', danke: 'Thank you!', danke_text: 'Your answers have reached your practice in encrypted form. You can close this window now.',
      unterschrift: 'Signature', neu_unterschreiben: 'Sign again', unterschrieben: 'signed', pflicht: 'Please answer this question.', zahl: 'Please enter a number.',
      klein: 'The number is too small (at least {n}).', gross: 'The number is too large (at most {n}).', datum: 'Please choose a date.', lang: 'The text is too long.',
      telefon: 'Please enter a phone number (digits, +, spaces).', email: 'Please enter a valid e-mail address.', einleitung: 'Please answer the following questions. You can go back at any time.',
      fehlgeschlagen: 'Sending failed. Please try again.', sprache: 'Language', sonstiges: 'Other', sonstiges_fehlt: 'Please write briefly what applies.'},
    tr: {weiter: 'İleri', zurueck: 'Geri', beginnen: 'Başla', ueberspringen: 'Atla', absenden: 'Şifreli gönder', ja: 'Evet', nein: 'Hayır',
      geb: 'Güvenliğiniz için: doğum tarihiniz', geb_fehlt: 'Lütfen doğum tarihinizi girin.', schloss: 'Bilgileriniz bu cihazda şifrelenir. Yalnızca muayenehaneniz okuyabilir.',
      frage: 'Soru {n} / {m}', hinweis: 'Bilgi', fragen: '{n} soru', bis_zu: 'En fazla {n} soru', gueltig: '{d} tarihine kadar geçerli', pruefen: 'Lütfen bilgilerinizi kontrol edin', fast: 'Neredeyse bitti',
      sendet: 'Şifreleniyor ve gönderiliyor …', gesendet: 'Gönderildi', bw_frage: 'Bizden ne kadar memnunsunuz?', bw_text: 'Değerlendirme anonimdir, yaklaşık bir dakika sürer ve Almancadır.', bw_knopf: 'Muayenehaneyi anonim değerlendir', danke: 'Teşekkür ederiz!', danke_text: 'Bilgileriniz şifreli olarak muayenehanenize ulaştı. Bu pencereyi şimdi kapatabilirsiniz.',
      unterschrift: 'İmza', neu_unterschreiben: 'Yeniden imzala', unterschrieben: 'imzalandı', pflicht: 'Lütfen bu soruyu yanıtlayın.', zahl: 'Lütfen bir sayı girin.',
      klein: 'Sayı çok küçük (en az {n}).', gross: 'Sayı çok büyük (en fazla {n}).', datum: 'Lütfen bir tarih seçin.', lang: 'Metin çok uzun.',
      telefon: 'Lütfen bir telefon numarası girin.', email: 'Lütfen geçerli bir e-posta adresi girin.', einleitung: 'Lütfen aşağıdaki soruları yanıtlayın. İstediğiniz zaman geri dönebilirsiniz.',
      fehlgeschlagen: 'Gönderilemedi. Lütfen tekrar deneyin.', sprache: 'Dil', sonstiges: 'Diğer', sonstiges_fehlt: 'Lütfen neyin geçerli olduğunu kısaca yazın.'},
    ar: {weiter: 'التالي', zurueck: 'رجوع', beginnen: 'ابدأ', ueberspringen: 'تخطي', absenden: 'إرسال مشفّر', ja: 'نعم', nein: 'لا',
      geb: 'للأمان: تاريخ ميلادك', geb_fehlt: 'يرجى إدخال تاريخ ميلادك.', schloss: 'يتم تشفير بياناتك على هذا الجهاز. لا تستطيع قراءتها إلا عيادتك.',
      frage: 'السؤال {n} من {m}', hinweis: 'ملاحظة', fragen: '{n} أسئلة', bis_zu: 'حتى {n} أسئلة', gueltig: 'صالح حتى {d}', pruefen: 'يرجى التحقق من بياناتك', fast: 'اقتربت من النهاية',
      sendet: 'جارٍ التشفير والإرسال …', gesendet: 'تم الإرسال', bw_frage: 'ما مدى رضاك عنا؟', bw_text: 'التقييم مجهول الهوية ويستغرق نحو دقيقة وهو باللغة الألمانية.', bw_knopf: 'تقييم العيادة دون ذكر الاسم', danke: 'شكرًا جزيلًا!', danke_text: 'وصلت بياناتك مشفّرة إلى عيادتك. يمكنك إغلاق هذه النافذة الآن.',
      unterschrift: 'التوقيع', neu_unterschreiben: 'التوقيع من جديد', unterschrieben: 'تم التوقيع', pflicht: 'يرجى الإجابة على هذا السؤال.', zahl: 'يرجى إدخال رقم.',
      klein: 'الرقم صغير جدًا (على الأقل {n}).', gross: 'الرقم كبير جدًا (على الأكثر {n}).', datum: 'يرجى اختيار تاريخ.', lang: 'النص طويل جدًا.',
      telefon: 'يرجى إدخال رقم هاتف.', email: 'يرجى إدخال عنوان بريد إلكتروني صالح.', einleitung: 'يرجى الإجابة على الأسئلة التالية. يمكنك الرجوع في أي وقت.',
      fehlgeschlagen: 'فشل الإرسال. يرجى المحاولة مرة أخرى.', sprache: 'اللغة', sonstiges: 'أخرى', sonstiges_fehlt: 'يرجى كتابة ما ينطبق باختصار.'},
    ru: {weiter: 'Далее', zurueck: 'Назад', beginnen: 'Начать', ueberspringen: 'Пропустить', absenden: 'Отправить зашифрованно', ja: 'Да', nein: 'Нет',
      geb: 'Для безопасности: ваша дата рождения', geb_fehlt: 'Пожалуйста, введите дату рождения.', schloss: 'Ваши данные шифруются на этом устройстве. Прочитать их может только ваша практика.',
      frage: 'Вопрос {n} из {m}', hinweis: 'Примечание', fragen: 'Вопросов: {n}', bis_zu: 'До {n} вопросов', gueltig: 'действительно до {d}', pruefen: 'Пожалуйста, проверьте свои ответы', fast: 'Почти готово',
      sendet: 'Шифрование и отправка …', gesendet: 'Отправлено', bw_frage: 'Насколько вы довольны нами?', bw_text: 'Опрос анонимный, занимает около минуты и проводится на немецком языке.', bw_knopf: 'Оценить практику анонимно', danke: 'Спасибо!', danke_text: 'Ваши ответы в зашифрованном виде поступили в вашу практику. Теперь окно можно закрыть.',
      unterschrift: 'Подпись', neu_unterschreiben: 'Подписать заново', unterschrieben: 'подписано', pflicht: 'Пожалуйста, ответьте на этот вопрос.', zahl: 'Пожалуйста, введите число.',
      klein: 'Число слишком маленькое (не менее {n}).', gross: 'Число слишком большое (не более {n}).', datum: 'Пожалуйста, выберите дату.', lang: 'Текст слишком длинный.',
      telefon: 'Пожалуйста, введите номер телефона.', email: 'Пожалуйста, введите действительный адрес эл. почты.', einleitung: 'Пожалуйста, ответьте на следующие вопросы. Вы можете вернуться назад в любой момент.',
      fehlgeschlagen: 'Не удалось отправить. Пожалуйста, попробуйте ещё раз.', sprache: 'Язык', sonstiges: 'Другое', sonstiges_fehlt: 'Пожалуйста, кратко напишите, что подходит.'},
    uk: {weiter: 'Далі', zurueck: 'Назад', beginnen: 'Почати', ueberspringen: 'Пропустити', absenden: 'Надіслати зашифровано', ja: 'Так', nein: 'Ні',
      geb: 'Для безпеки: ваша дата народження', geb_fehlt: 'Будь ласка, введіть дату народження.', schloss: 'Ваші дані шифруються на цьому пристрої. Прочитати їх може лише ваша практика.',
      frage: 'Питання {n} з {m}', hinweis: 'Примітка', fragen: 'Питань: {n}', bis_zu: 'До {n} питань', gueltig: 'дійсно до {d}', pruefen: 'Будь ласка, перевірте свої відповіді', fast: 'Майже готово',
      sendet: 'Шифрування та надсилання …', gesendet: 'Надіслано', bw_frage: 'Наскільки ви задоволені нами?', bw_text: 'Опитування анонімне, триває близько хвилини і проводиться німецькою мовою.', bw_knopf: 'Оцінити практику анонімно', danke: 'Дякуємо!', danke_text: 'Ваші відповіді у зашифрованому вигляді надійшли до вашої практики. Тепер вікно можна закрити.',
      unterschrift: 'Підпис', neu_unterschreiben: 'Підписати знову', unterschrieben: 'підписано', pflicht: 'Будь ласка, дайте відповідь на це питання.', zahl: 'Будь ласка, введіть число.',
      klein: 'Число замале (щонайменше {n}).', gross: 'Число завелике (щонайбільше {n}).', datum: 'Будь ласка, виберіть дату.', lang: 'Текст задовгий.',
      telefon: 'Будь ласка, введіть номер телефону.', email: 'Будь ласка, введіть дійсну адресу ел. пошти.', einleitung: 'Будь ласка, дайте відповіді на наступні питання. Ви можете повернутися назад будь-коли.',
      fehlgeschlagen: 'Не вдалося надіслати. Спробуйте ще раз.', sprache: 'Мова', sonstiges: 'Інше', sonstiges_fehlt: 'Будь ласка, коротко напишіть, що підходить.'},
    pl: {weiter: 'Dalej', zurueck: 'Wstecz', beginnen: 'Rozpocznij', ueberspringen: 'Pomiń', absenden: 'Wyślij zaszyfrowane', ja: 'Tak', nein: 'Nie',
      geb: 'Dla bezpieczeństwa: Twoja data urodzenia', geb_fehlt: 'Proszę podać datę urodzenia.', schloss: 'Twoje dane są szyfrowane na tym urządzeniu. Tylko Twoja przychodnia może je odczytać.',
      frage: 'Pytanie {n} z {m}', hinweis: 'Wskazówka', fragen: 'Pytań: {n}', bis_zu: 'Do {n} pytań', gueltig: 'ważne do {d}', pruefen: 'Proszę sprawdzić swoje odpowiedzi', fast: 'Prawie gotowe',
      sendet: 'Szyfrowanie i wysyłanie …', gesendet: 'Wysłano', bw_frage: 'Czy są Państwo z nas zadowoleni?', bw_text: 'Ankieta jest anonimowa, trwa około minuty i jest w języku niemieckim.', bw_knopf: 'Oceń przychodnię anonimowo', danke: 'Dziękujemy!', danke_text: 'Twoje odpowiedzi dotarły zaszyfrowane do przychodni. Możesz teraz zamknąć to okno.',
      unterschrift: 'Podpis', neu_unterschreiben: 'Podpisz ponownie', unterschrieben: 'podpisano', pflicht: 'Proszę odpowiedzieć na to pytanie.', zahl: 'Proszę podać liczbę.',
      klein: 'Liczba jest za mała (co najmniej {n}).', gross: 'Liczba jest za duża (najwyżej {n}).', datum: 'Proszę wybrać datę.', lang: 'Tekst jest za długi.',
      telefon: 'Proszę podać numer telefonu.', email: 'Proszę podać prawidłowy adres e-mail.', einleitung: 'Proszę odpowiedzieć na poniższe pytania. W każdej chwili możesz wrócić.',
      fehlgeschlagen: 'Wysyłanie nie powiodło się. Spróbuj ponownie.', sprache: 'Język', sonstiges: 'Inne', sonstiges_fehlt: 'Proszę krótko napisać, co dotyczy.'},
    ro: {weiter: 'Înainte', zurueck: 'Înapoi', beginnen: 'Începe', ueberspringen: 'Sari peste', absenden: 'Trimite criptat', ja: 'Da', nein: 'Nu',
      geb: 'Pentru siguranță: data nașterii', geb_fehlt: 'Vă rugăm să introduceți data nașterii.', schloss: 'Datele dvs. sunt criptate pe acest dispozitiv. Doar cabinetul dvs. le poate citi.',
      frage: 'Întrebarea {n} din {m}', hinweis: 'Notă', fragen: '{n} întrebări', bis_zu: 'Până la {n} întrebări', gueltig: 'valabil până la {d}', pruefen: 'Vă rugăm să verificați răspunsurile', fast: 'Aproape gata',
      sendet: 'Se criptează și se trimite …', gesendet: 'Trimis', bw_frage: 'Cât de mulțumit(ă) sunteți de noi?', bw_text: 'Evaluarea este anonimă, durează aproximativ un minut și este în limba germană.', bw_knopf: 'Evaluați cabinetul anonim', danke: 'Vă mulțumim!', danke_text: 'Răspunsurile dvs. au ajuns criptate la cabinet. Acum puteți închide această fereastră.',
      unterschrift: 'Semnătură', neu_unterschreiben: 'Semnați din nou', unterschrieben: 'semnat', pflicht: 'Vă rugăm să răspundeți la această întrebare.', zahl: 'Vă rugăm să introduceți un număr.',
      klein: 'Numărul este prea mic (cel puțin {n}).', gross: 'Numărul este prea mare (cel mult {n}).', datum: 'Vă rugăm să alegeți o dată.', lang: 'Textul este prea lung.',
      telefon: 'Vă rugăm să introduceți un număr de telefon.', email: 'Vă rugăm să introduceți o adresă de e-mail validă.', einleitung: 'Vă rugăm să răspundeți la următoarele întrebări. Puteți reveni oricând.',
      fehlgeschlagen: 'Trimiterea a eșuat. Încercați din nou.', sprache: 'Limba', sonstiges: 'Altele', sonstiges_fehlt: 'Vă rugăm să scrieți pe scurt ce se aplică.'},
    fr: {weiter: 'Suivant', zurueck: 'Retour', beginnen: 'Commencer', ueberspringen: 'Passer', absenden: 'Envoyer chiffré', ja: 'Oui', nein: 'Non',
      geb: 'Pour votre sécurité : votre date de naissance', geb_fehlt: 'Veuillez saisir votre date de naissance.', schloss: 'Vos réponses sont chiffrées sur cet appareil. Seul votre cabinet peut les lire.',
      frage: 'Question {n} sur {m}', hinweis: 'Remarque', fragen: '{n} questions', bis_zu: 'Jusqu’à {n} questions', gueltig: 'valable jusqu’au {d}', pruefen: 'Veuillez vérifier vos réponses', fast: 'Presque terminé',
      sendet: 'Chiffrement et envoi …', gesendet: 'Envoyé', bw_frage: 'Êtes-vous satisfait(e) de notre cabinet ?', bw_text: 'L’évaluation est anonyme, dure environ une minute et est en allemand.', bw_knopf: 'Évaluer le cabinet anonymement', danke: 'Merci !', danke_text: 'Vos réponses sont arrivées chiffrées à votre cabinet. Vous pouvez fermer cette fenêtre.',
      unterschrift: 'Signature', neu_unterschreiben: 'Signer à nouveau', unterschrieben: 'signé', pflicht: 'Veuillez répondre à cette question.', zahl: 'Veuillez saisir un nombre.',
      klein: 'Le nombre est trop petit (au moins {n}).', gross: 'Le nombre est trop grand (au plus {n}).', datum: 'Veuillez choisir une date.', lang: 'Le texte est trop long.',
      telefon: 'Veuillez saisir un numéro de téléphone.', email: 'Veuillez saisir une adresse e-mail valide.', einleitung: 'Veuillez répondre aux questions suivantes. Vous pouvez revenir en arrière à tout moment.',
      fehlgeschlagen: 'L’envoi a échoué. Veuillez réessayer.', sprache: 'Langue', sonstiges: 'Autre', sonstiges_fehlt: 'Veuillez indiquer brièvement ce qui s’applique.'},
    it: {weiter: 'Avanti', zurueck: 'Indietro', beginnen: 'Inizia', ueberspringen: 'Salta', absenden: 'Invia cifrato', ja: 'Sì', nein: 'No',
      geb: 'Per sicurezza: la sua data di nascita', geb_fehlt: 'Inserisca la sua data di nascita.', schloss: 'I suoi dati vengono cifrati su questo dispositivo. Solo il suo studio può leggerli.',
      frage: 'Domanda {n} di {m}', hinweis: 'Nota', fragen: '{n} domande', bis_zu: 'Fino a {n} domande', gueltig: 'valido fino al {d}', pruefen: 'Controlli le sue risposte', fast: 'Quasi finito',
      sendet: 'Cifratura e invio …', gesendet: 'Inviato', bw_frage: 'È soddisfatto/a del nostro studio?', bw_text: 'La valutazione è anonima, dura circa un minuto ed è in tedesco.', bw_knopf: 'Valuta lo studio in forma anonima', danke: 'Grazie!', danke_text: 'Le sue risposte sono arrivate cifrate allo studio. Ora può chiudere questa finestra.',
      unterschrift: 'Firma', neu_unterschreiben: 'Firma di nuovo', unterschrieben: 'firmato', pflicht: 'Risponda a questa domanda.', zahl: 'Inserisca un numero.',
      klein: 'Il numero è troppo piccolo (almeno {n}).', gross: 'Il numero è troppo grande (al massimo {n}).', datum: 'Scelga una data.', lang: 'Il testo è troppo lungo.',
      telefon: 'Inserisca un numero di telefono.', email: 'Inserisca un indirizzo e-mail valido.', einleitung: 'Risponda alle seguenti domande. Può tornare indietro in qualsiasi momento.',
      fehlgeschlagen: 'Invio non riuscito. Riprovi.', sprache: 'Lingua', sonstiges: 'Altro', sonstiges_fehlt: 'Scriva brevemente che cosa vale per Lei.'},
    es: {weiter: 'Siguiente', zurueck: 'Atrás', beginnen: 'Empezar', ueberspringen: 'Omitir', absenden: 'Enviar cifrado', ja: 'Sí', nein: 'No',
      geb: 'Por seguridad: su fecha de nacimiento', geb_fehlt: 'Introduzca su fecha de nacimiento.', schloss: 'Sus datos se cifran en este dispositivo. Solo su consulta puede leerlos.',
      frage: 'Pregunta {n} de {m}', hinweis: 'Nota', fragen: '{n} preguntas', bis_zu: 'Hasta {n} preguntas', gueltig: 'válido hasta el {d}', pruefen: 'Revise sus respuestas', fast: 'Casi listo',
      sendet: 'Cifrando y enviando …', gesendet: 'Enviado', bw_frage: '¿Está satisfecho/a con nosotros?', bw_text: 'La valoración es anónima, dura aproximadamente un minuto y está en alemán.', bw_knopf: 'Valorar la consulta de forma anónima', danke: '¡Gracias!', danke_text: 'Sus respuestas han llegado cifradas a su consulta. Ya puede cerrar esta ventana.',
      unterschrift: 'Firma', neu_unterschreiben: 'Firmar de nuevo', unterschrieben: 'firmado', pflicht: 'Responda a esta pregunta.', zahl: 'Introduzca un número.',
      klein: 'El número es demasiado pequeño (al menos {n}).', gross: 'El número es demasiado grande (como máximo {n}).', datum: 'Elija una fecha.', lang: 'El texto es demasiado largo.',
      telefon: 'Introduzca un número de teléfono.', email: 'Introduzca una dirección de correo válida.', einleitung: 'Responda a las siguientes preguntas. Puede volver atrás en cualquier momento.',
      fehlgeschlagen: 'No se pudo enviar. Inténtelo de nuevo.', sprache: 'Idioma', sonstiges: 'Otro', sonstiges_fehlt: 'Escriba brevemente lo que corresponda.'}
  };
  /** Feste Texte der Fachbausteine (Rauchen, Größe und Gewicht): stehen nicht im Bogen, deshalb hier in allen Sprachen. */
  var FACHWOERTER = {
    de: {frueher: 'Früher', nie: 'Nein, nie', zig: 'Wie viele Zigaretten pro Tag?', jahre: 'Seit wie vielen Jahren?', jahre_frueher: 'Wie viele Jahre haben Sie geraucht?', seit: 'Vor wie vielen Jahren haben Sie aufgehört?', groesse: 'Größe', gewicht: 'Gewicht', rauchen: 'Rauchen Sie?', koerper: 'Wie groß und wie schwer sind Sie?', zig_kurz: 'Zigaretten pro Tag', jahre_kurz: 'Jahre geraucht', seit_kurz: 'Jahre seit dem Aufhören'},
    en: {frueher: 'In the past', nie: 'No, never', zig: 'How many cigarettes per day?', jahre: 'For how many years?', jahre_frueher: 'For how many years did you smoke?', seit: 'How many years ago did you stop?', groesse: 'Height', gewicht: 'Weight', rauchen: 'Do you smoke?', koerper: 'What are your height and weight?', zig_kurz: 'Cigarettes per day', jahre_kurz: 'Years of smoking', seit_kurz: 'Years since stopping'},
    tr: {frueher: 'Eskiden', nie: 'Hayır, hiç', zig: 'Günde kaç sigara?', jahre: 'Kaç yıldır?', jahre_frueher: 'Kaç yıl sigara içtiniz?', seit: 'Kaç yıl önce bıraktınız?', groesse: 'Boy', gewicht: 'Kilo', rauchen: 'Sigara içiyor musunuz?', koerper: 'Boyunuz ve kilonuz nedir?', zig_kurz: 'Günde sigara', jahre_kurz: 'Sigara içilen yıl', seit_kurz: 'Bıraktıktan sonraki yıl'},
    ar: {frueher: 'سابقًا', nie: 'لا، أبدًا', zig: 'كم سيجارة في اليوم؟', jahre: 'منذ كم سنة؟', jahre_frueher: 'كم سنة دخّنت؟', seit: 'قبل كم سنة توقفت عن التدخين؟', groesse: 'الطول', gewicht: 'الوزن', rauchen: 'هل تدخّن؟', koerper: 'كم يبلغ طولك ووزنك؟', zig_kurz: 'عدد السجائر في اليوم', jahre_kurz: 'سنوات التدخين', seit_kurz: 'السنوات منذ التوقف'},
    ru: {frueher: 'Раньше', nie: 'Нет, никогда', zig: 'Сколько сигарет в день?', jahre: 'Сколько лет?', jahre_frueher: 'Сколько лет вы курили?', seit: 'Сколько лет назад вы бросили?', groesse: 'Рост', gewicht: 'Вес', rauchen: 'Вы курите?', koerper: 'Какой у вас рост и вес?', zig_kurz: 'Сигарет в день', jahre_kurz: 'Лет курения', seit_kurz: 'Лет после отказа'},
    uk: {frueher: 'Раніше', nie: 'Ні, ніколи', zig: 'Скільки сигарет на день?', jahre: 'Скільки років?', jahre_frueher: 'Скільки років ви курили?', seit: 'Скільки років тому ви кинули?', groesse: 'Зріст', gewicht: 'Вага', rauchen: 'Чи курите ви?', koerper: 'Який у вас зріст і вага?', zig_kurz: 'Сигарет на день', jahre_kurz: 'Років куріння', seit_kurz: 'Років після відмови'},
    pl: {frueher: 'Dawniej', nie: 'Nie, nigdy', zig: 'Ile papierosów dziennie?', jahre: 'Od ilu lat?', jahre_frueher: 'Przez ile lat palił(a) Pan/Pani?', seit: 'Ile lat temu przestał(a) Pan/Pani palić?', groesse: 'Wzrost', gewicht: 'Waga', rauchen: 'Czy pali Pan/Pani?', koerper: 'Jaki jest Pana/Pani wzrost i waga?', zig_kurz: 'Papierosów dziennie', jahre_kurz: 'Lata palenia', seit_kurz: 'Lata od rzucenia'},
    ro: {frueher: 'În trecut', nie: 'Nu, niciodată', zig: 'Câte țigări pe zi?', jahre: 'De câți ani?', jahre_frueher: 'Câți ani ați fumat?', seit: 'Acum câți ani v-ați lăsat?', groesse: 'Înălțime', gewicht: 'Greutate', rauchen: 'Fumați?', koerper: 'Ce înălțime și ce greutate aveți?', zig_kurz: 'Țigări pe zi', jahre_kurz: 'Ani de fumat', seit_kurz: 'Ani de la renunțare'},
    fr: {frueher: 'Autrefois', nie: 'Non, jamais', zig: 'Combien de cigarettes par jour ?', jahre: 'Depuis combien d’années ?', jahre_frueher: 'Pendant combien d’années avez-vous fumé ?', seit: 'Il y a combien d’années avez-vous arrêté ?', groesse: 'Taille', gewicht: 'Poids', rauchen: 'Fumez-vous ?', koerper: 'Quels sont votre taille et votre poids ?', zig_kurz: 'Cigarettes par jour', jahre_kurz: 'Années de tabagisme', seit_kurz: 'Années depuis l’arrêt'},
    it: {frueher: 'In passato', nie: 'No, mai', zig: 'Quante sigarette al giorno?', jahre: 'Da quanti anni?', jahre_frueher: 'Per quanti anni ha fumato?', seit: 'Quanti anni fa ha smesso?', groesse: 'Altezza', gewicht: 'Peso', rauchen: 'Lei fuma?', koerper: 'Quali sono la sua altezza e il suo peso?', zig_kurz: 'Sigarette al giorno', jahre_kurz: 'Anni di fumo', seit_kurz: 'Anni da quando ha smesso'},
    es: {frueher: 'Antes', nie: 'No, nunca', zig: '¿Cuántos cigarrillos al día?', jahre: '¿Desde hace cuántos años?', jahre_frueher: '¿Durante cuántos años fumó?', seit: '¿Hace cuántos años lo dejó?', groesse: 'Estatura', gewicht: 'Peso', rauchen: '¿Fuma usted?', koerper: '¿Cuáles son su estatura y su peso?', zig_kurz: 'Cigarrillos al día', jahre_kurz: 'Años fumando', seit_kurz: 'Años desde que lo dejó'}
  };
  Object.keys(FACHWOERTER).forEach(function (c) { Object.keys(FACHWOERTER[c]).forEach(function (k) { WOERTER[c]['f_' + k] = FACHWOERTER[c][k]; }); });
  /** Feste Texte der Zeichnung je Sprache, Reihenfolge wie ZEICHENFOLGE. Rechts und links aus Sicht des Patienten. */
  var ZEICHENFOLGE = 'zeichnung z_malen z_ohne z_zurueck z_weg z_da z_voll z_farbe z_vorn z_hinten z_rs z_ls z_r z_l z_hl z_hr z_hruecken z_hflaeche z_fl z_fr z_foben z_fsohle z_kl z_kr'.split(' ');
  var ZEICHENWOERTER = {
    de: ['Wo tut es weh?', 'Bitte mit dem Finger einzeichnen.', 'Nichts einzuzeichnen? Dann einfach „{w}“.', 'Rückgängig', 'Alles löschen', 'eingezeichnet', 'Mehr passt nicht auf das Bild. Bitte etwas rückgängig machen oder weitergehen.', 'Farbe', 'vorn', 'hinten', 'rechte Seite', 'linke Seite', 'rechts', 'links', 'linke Hand', 'rechte Hand', 'Handrücken', 'Handfläche', 'linker Fuß', 'rechter Fuß', 'von oben', 'Fußsohle', 'linkes Knie', 'rechtes Knie'],
    en: ['Where does it hurt?', 'Please draw with your finger.', 'Nothing to draw? Then just tap “{w}”.', 'Undo', 'Clear all', 'drawn in', 'No more fits on the picture. Please undo something or continue.', 'Colour', 'front', 'back', 'right side', 'left side', 'right', 'left', 'left hand', 'right hand', 'back of the hand', 'palm', 'left foot', 'right foot', 'from above', 'sole', 'left knee', 'right knee'],
    tr: ['Nereniz ağrıyor?', 'Lütfen parmağınızla çizin.', 'Çizecek bir şey yok mu? O zaman “{w}” düğmesine dokunun.', 'Geri al', 'Tümünü sil', 'çizildi', 'Resme daha fazlası sığmıyor. Lütfen bir şeyi geri alın veya devam edin.', 'Renk', 'ön', 'arka', 'sağ taraf', 'sol taraf', 'sağ', 'sol', 'sol el', 'sağ el', 'el sırtı', 'avuç içi', 'sol ayak', 'sağ ayak', 'üstten', 'ayak tabanı', 'sol diz', 'sağ diz'],
    ar: ['أين تشعر بالألم؟', 'يرجى الرسم بإصبعك.', 'لا شيء لترسمه؟ اضغط ببساطة على «{w}».', 'تراجع', 'مسح الكل', 'تم الرسم', 'لا يمكن إضافة المزيد إلى الصورة. يرجى التراجع عن شيء أو المتابعة.', 'اللون', 'من الأمام', 'من الخلف', 'الجانب الأيمن', 'الجانب الأيسر', 'يمين', 'يسار', 'اليد اليسرى', 'اليد اليمنى', 'ظهر اليد', 'راحة اليد', 'القدم اليسرى', 'القدم اليمنى', 'من الأعلى', 'باطن القدم', 'الركبة اليسرى', 'الركبة اليمنى'],
    ru: ['Где у вас болит?', 'Пожалуйста, нарисуйте пальцем.', 'Нечего рисовать? Просто нажмите «{w}».', 'Отменить', 'Удалить всё', 'отмечено', 'Больше на рисунок не помещается. Отмените что-нибудь или продолжайте.', 'Цвет', 'спереди', 'сзади', 'правая сторона', 'левая сторона', 'справа', 'слева', 'левая рука', 'правая рука', 'тыльная сторона кисти', 'ладонь', 'левая стопа', 'правая стопа', 'сверху', 'подошва', 'левое колено', 'правое колено'],
    uk: ['Де у вас болить?', 'Будь ласка, намалюйте пальцем.', 'Нічого малювати? Просто натисніть «{w}».', 'Скасувати', 'Видалити все', 'позначено', 'Більше на малюнок не вміщується. Скасуйте щось або продовжуйте.', 'Колір', 'спереду', 'ззаду', 'правий бік', 'лівий бік', 'справа', 'зліва', 'ліва рука', 'права рука', 'тильний бік кисті', 'долоня', 'ліва стопа', 'права стопа', 'зверху', 'підошва', 'ліве коліно', 'праве коліно'],
    pl: ['Gdzie Panią/Pana boli?', 'Proszę narysować palcem.', 'Nie ma nic do narysowania? Proszę po prostu wybrać „{w}”.', 'Cofnij', 'Usuń wszystko', 'zaznaczono', 'Więcej nie zmieści się na obrazku. Proszę coś cofnąć lub przejść dalej.', 'Kolor', 'przód', 'tył', 'prawa strona', 'lewa strona', 'prawa', 'lewa', 'lewa dłoń', 'prawa dłoń', 'grzbiet dłoni', 'wnętrze dłoni', 'lewa stopa', 'prawa stopa', 'z góry', 'podeszwa', 'lewe kolano', 'prawe kolano'],
    ro: ['Unde vă doare?', 'Vă rugăm să desenați cu degetul.', 'Nimic de desenat? Atingeți pur și simplu „{w}”.', 'Anulați ultima linie', 'Ștergeți tot', 'desenat', 'Nu mai încape nimic pe imagine. Anulați ceva sau continuați.', 'Culoare', 'din față', 'din spate', 'partea dreaptă', 'partea stângă', 'dreapta', 'stânga', 'mâna stângă', 'mâna dreaptă', 'dosul mâinii', 'palma', 'piciorul stâng', 'piciorul drept', 'de sus', 'talpa', 'genunchiul stâng', 'genunchiul drept'],
    fr: ['Où avez-vous mal ?', 'Veuillez dessiner avec le doigt.', 'Rien à dessiner ? Appuyez simplement sur « {w} ».', 'Annuler', 'Tout effacer', 'dessiné', 'L’image est pleine. Veuillez annuler un trait ou continuer.', 'Couleur', 'de face', 'de dos', 'côté droit', 'côté gauche', 'droite', 'gauche', 'main gauche', 'main droite', 'dos de la main', 'paume', 'pied gauche', 'pied droit', 'vu de dessus', 'plante du pied', 'genou gauche', 'genou droit'],
    it: ['Dove le fa male?', 'Disegni con il dito.', 'Niente da disegnare? Tocchi semplicemente «{w}».', 'Annulla', 'Cancella tutto', 'disegnato', 'Sull’immagine non c’è più spazio. Annulli qualcosa o continui.', 'Colore', 'davanti', 'dietro', 'lato destro', 'lato sinistro', 'destra', 'sinistra', 'mano sinistra', 'mano destra', 'dorso della mano', 'palmo', 'piede sinistro', 'piede destro', 'dall’alto', 'pianta del piede', 'ginocchio sinistro', 'ginocchio destro'],
    es: ['¿Dónde le duele?', 'Dibuje con el dedo.', '¿Nada que dibujar? Pulse simplemente «{w}».', 'Deshacer', 'Borrar todo', 'dibujado', 'No cabe nada más en la imagen. Deshaga algo o continúe.', 'Color', 'delante', 'detrás', 'lado derecho', 'lado izquierdo', 'derecha', 'izquierda', 'mano izquierda', 'mano derecha', 'dorso de la mano', 'palma', 'pie izquierdo', 'pie derecho', 'desde arriba', 'planta del pie', 'rodilla izquierda', 'rodilla derecha']
  };
  Object.keys(ZEICHENWOERTER).forEach(function (c) { ZEICHENFOLGE.forEach(function (k, i) { WOERTER[c]['f_' + k] = ZEICHENWOERTER[c][i]; }); });
  /** Dokumente hochladen (d_…), Reihenfolge wie DOKFOLGE. */
  var DOKFOLGE = 'dokumente d_foto d_datei d_seite d_mehr d_was d_was_fehlt d_sonst d_dok d_s d_seiten d_frueher d_spaeter d_drehen d_weg d_ohne_bild d_arbeit d_unlesbar d_kennwort d_gross d_viel d_hoch d_fehler d_tipp'.split(' ');
  var DOKWOERTER = {
    de: ['Unterlagen für Ihren Termin', 'Foto aufnehmen', 'Fotos oder PDF auswählen', 'Nächste Seite fotografieren', 'Weiteres Dokument', 'Was ist das?', 'Bitte wählen Sie bei jedem Dokument, was es ist.', 'Anderes Dokument', 'Dokument {n}', 'Seite {n}', '{n} Seiten', 'Nach vorn', 'Nach hinten', 'Drehen', 'Entfernen', 'Vorschau hier nicht möglich. Die Praxis kann das Bild öffnen.', 'Das Bild wird vorbereitet. Bitte kurz warten.', 'Diese Datei lässt sich nicht öffnen. Möglich sind Fotos und PDF.', 'Diese PDF ist mit einem Kennwort geschützt. Bitte fotografieren Sie stattdessen die Seiten.', 'Diese Datei ist zu groß (höchstens {n} MB).', 'Mehr passt hier nicht hinein. Den Rest bringen Sie bitte zum Termin mit.', 'Dokumente werden verschlüsselt übertragen: {p} %', 'Die Übertragung wurde unterbrochen. Bitte tippen Sie noch einmal auf „{w}“. Was schon übertragen ist, bleibt erhalten.', 'Bitte gerade von oben, bei gutem Licht und ohne Schatten fotografieren.'],
    en: ['Documents for your appointment', 'Take a photo', 'Choose photos or PDF', 'Photograph next page', 'Another document', 'What is this?', 'Please choose what each document is.', 'Other document', 'Document {n}', 'Page {n}', '{n} pages', 'Move forward', 'Move back', 'Rotate', 'Remove', 'No preview here. The practice can open the picture.', 'The picture is being prepared. Please wait a moment.', 'This file cannot be opened. Photos and PDF are possible.', 'This PDF is password-protected. Please photograph the pages instead.', 'This file is too large (maximum {n} MB).', 'No more fits here. Please bring the rest to your appointment.', 'Documents are being sent encrypted: {p} %', 'The transfer was interrupted. Please tap “{w}” again. What has already been sent is kept.', 'Please photograph straight from above, in good light and without shadows.'],
    tr: ['Randevunuz için belgeler', 'Fotoğraf çek', 'Fotoğraf veya PDF seç', 'Sonraki sayfayı çek', 'Başka belge', 'Bu nedir?', 'Lütfen her belgenin ne olduğunu seçin.', 'Başka bir belge', 'Belge {n}', 'Sayfa {n}', '{n} sayfa', 'Öne al', 'Arkaya al', 'Döndür', 'Kaldır', 'Burada önizleme yok. Muayenehane resmi açabilir.', 'Resim hazırlanıyor. Lütfen biraz bekleyin.', 'Bu dosya açılamıyor. Fotoğraf ve PDF gönderebilirsiniz.', 'Bu PDF parola korumalı. Lütfen bunun yerine sayfaların fotoğrafını çekin.', 'Bu dosya çok büyük (en fazla {n} MB).', 'Buraya daha fazlası sığmıyor. Lütfen kalanını randevuya getirin.', 'Belgeler şifreli olarak gönderiliyor: % {p}', 'Aktarım kesildi. Lütfen tekrar “{w}” düğmesine dokunun. Gönderilenler korunur.', 'Lütfen tam yukarıdan, iyi ışıkta ve gölgesiz fotoğraf çekin.'],
    ar: ['مستندات لموعدك', 'التقاط صورة', 'اختيار صور أو ملف PDF', 'تصوير الصفحة التالية', 'مستند آخر', 'ما هذا؟', 'يرجى تحديد نوع كل مستند.', 'مستند من نوع آخر', 'المستند {n}', 'الصفحة {n}', 'عدد الصفحات: {n}', 'إلى الأمام', 'إلى الخلف', 'تدوير', 'إزالة', 'لا يمكن عرض الصورة هنا. تستطيع العيادة فتحها.', 'يجري تجهيز الصورة. يرجى الانتظار قليلًا.', 'لا يمكن فتح هذا الملف. يمكن إرسال الصور وملفات PDF.', 'ملف PDF هذا محمي بكلمة مرور. يرجى تصوير الصفحات بدلًا من ذلك.', 'هذا الملف كبير جدًا (الحد الأقصى {n} ميغابايت).', 'لا يمكن إضافة المزيد هنا. يرجى إحضار الباقي إلى الموعد.', 'يتم إرسال المستندات مشفّرة: {p} %', 'انقطع الإرسال. يرجى الضغط مرة أخرى على «{w}». ما تم إرساله يبقى محفوظًا.', 'يرجى التصوير من الأعلى مباشرة وبإضاءة جيدة ومن دون ظلال.'],
    ru: ['Документы к вашему приёму', 'Сделать фото', 'Выбрать фото или PDF', 'Сфотографировать следующую страницу', 'Ещё один документ', 'Что это?', 'Пожалуйста, укажите для каждого документа, что это.', 'Другой документ', 'Документ {n}', 'Страница {n}', 'Страниц: {n}', 'Переместить вперёд', 'Переместить назад', 'Повернуть', 'Удалить', 'Предпросмотр здесь невозможен. В практике смогут открыть изображение.', 'Изображение подготавливается. Пожалуйста, подождите.', 'Этот файл не открывается. Можно отправить фото и PDF.', 'Этот PDF защищён паролем. Пожалуйста, сфотографируйте страницы.', 'Этот файл слишком большой (не более {n} МБ).', 'Больше сюда не помещается. Остальное, пожалуйста, возьмите с собой на приём.', 'Документы передаются в зашифрованном виде: {p} %', 'Передача прервалась. Пожалуйста, нажмите «{w}» ещё раз. Уже переданное сохранится.', 'Фотографируйте прямо сверху, при хорошем свете и без теней.'],
    uk: ['Документи до вашого прийому', 'Зробити фото', 'Вибрати фото або PDF', 'Сфотографувати наступну сторінку', 'Ще один документ', 'Що це?', 'Будь ласка, вкажіть для кожного документа, що це.', 'Інший документ', 'Документ {n}', 'Сторінка {n}', 'Сторінок: {n}', 'Перемістити вперед', 'Перемістити назад', 'Повернути', 'Видалити', 'Попередній перегляд тут неможливий. У практиці зможуть відкрити зображення.', 'Зображення готується. Будь ласка, зачекайте.', 'Цей файл не відкривається. Можна надіслати фото та PDF.', 'Цей PDF захищено паролем. Будь ласка, сфотографуйте сторінки.', 'Цей файл завеликий (не більше {n} МБ).', 'Більше сюди не вміщується. Решту, будь ласка, візьміть із собою на прийом.', 'Документи передаються в зашифрованому вигляді: {p} %', 'Передавання перервалося. Будь ласка, натисніть «{w}» ще раз. Уже передане збережеться.', 'Фотографуйте прямо згори, за гарного світла й без тіней.'],
    pl: ['Dokumenty na wizytę', 'Zrób zdjęcie', 'Wybierz zdjęcia lub PDF', 'Sfotografuj następną stronę', 'Kolejny dokument', 'Co to jest?', 'Proszę przy każdym dokumencie wybrać, co to jest.', 'Inny dokument', 'Dokument {n}', 'Strona {n}', 'Liczba stron: {n}', 'Przesuń do przodu', 'Przesuń do tyłu', 'Obróć', 'Usuń', 'Podgląd jest tu niemożliwy. Przychodnia może otworzyć zdjęcie.', 'Zdjęcie jest przygotowywane. Proszę chwilę poczekać.', 'Nie można otworzyć tego pliku. Możliwe są zdjęcia i PDF.', 'Ten PDF jest chroniony hasłem. Proszę zamiast tego sfotografować strony.', 'Ten plik jest za duży (najwyżej {n} MB).', 'Więcej się tu nie zmieści. Resztę proszę przynieść na wizytę.', 'Dokumenty są przesyłane w postaci zaszyfrowanej: {p} %', 'Przesyłanie zostało przerwane. Proszę ponownie wybrać „{w}”. To, co już przesłano, pozostaje.', 'Proszę fotografować prosto z góry, przy dobrym świetle i bez cieni.'],
    ro: ['Documente pentru programarea dumneavoastră', 'Faceți o fotografie', 'Alegeți fotografii sau PDF', 'Fotografiați pagina următoare', 'Alt document', 'Ce este acesta?', 'Vă rugăm să alegeți ce este fiecare document.', 'Un alt fel de document', 'Document {n}', 'Pagina {n}', '{n} pagini', 'Mutați în față', 'Mutați în spate', 'Rotiți', 'Eliminați', 'Previzualizarea nu este posibilă aici. Cabinetul poate deschide imaginea.', 'Imaginea se pregătește. Vă rugăm să așteptați puțin.', 'Acest fișier nu poate fi deschis. Sunt posibile fotografii și PDF.', 'Acest PDF este protejat cu parolă. Vă rugăm să fotografiați paginile.', 'Acest fișier este prea mare (cel mult {n} MB).', 'Nu mai încape nimic aici. Vă rugăm să aduceți restul la programare.', 'Documentele se trimit criptat: {p} %', 'Transmiterea a fost întreruptă. Atingeți din nou „{w}”. Ce s-a trimis deja se păstrează.', 'Vă rugăm să fotografiați drept de sus, la lumină bună și fără umbre.'],
    fr: ['Documents pour votre rendez-vous', 'Prendre une photo', 'Choisir des photos ou un PDF', 'Photographier la page suivante', 'Autre document', 'Qu’est-ce que c’est ?', 'Veuillez indiquer pour chaque document de quoi il s’agit.', 'Document d’un autre type', 'Document {n}', 'Page {n}', '{n} pages', 'Avancer', 'Reculer', 'Tourner', 'Supprimer', 'Aperçu impossible ici. Le cabinet peut ouvrir l’image.', 'L’image est en préparation. Veuillez patienter un instant.', 'Ce fichier ne peut pas être ouvert. Les photos et les PDF sont possibles.', 'Ce PDF est protégé par un mot de passe. Veuillez plutôt photographier les pages.', 'Ce fichier est trop volumineux ({n} Mo au maximum).', 'Il n’y a plus de place ici. Veuillez apporter le reste au rendez-vous.', 'Les documents sont transmis chiffrés : {p} %', 'La transmission a été interrompue. Veuillez appuyer de nouveau sur « {w} ». Ce qui est déjà transmis est conservé.', 'Photographiez bien à la verticale, avec une bonne lumière et sans ombre.'],
    it: ['Documenti per il suo appuntamento', 'Scatta una foto', 'Scegli foto o PDF', 'Fotografa la pagina successiva', 'Altro documento', 'Che cos’è?', 'Indichi per ogni documento di che cosa si tratta.', 'Documento di altro tipo', 'Documento {n}', 'Pagina {n}', '{n} pagine', 'Sposta avanti', 'Sposta indietro', 'Ruota', 'Rimuovi', 'Anteprima non possibile qui. Lo studio può aprire l’immagine.', 'L’immagine è in preparazione. Attenda un momento.', 'Questo file non si può aprire. Sono possibili foto e PDF.', 'Questo PDF è protetto da password. Fotografi invece le pagine.', 'Questo file è troppo grande (al massimo {n} MB).', 'Qui non c’è più spazio. Porti il resto all’appuntamento.', 'I documenti vengono trasmessi cifrati: {p} %', 'La trasmissione è stata interrotta. Tocchi di nuovo “{w}”. Ciò che è già stato trasmesso resta salvato.', 'Fotografi dritto dall’alto, con buona luce e senza ombre.'],
    es: ['Documentos para su cita', 'Hacer una foto', 'Elegir fotos o PDF', 'Fotografiar la página siguiente', 'Otro documento', '¿Qué es esto?', 'Indique qué es cada documento.', 'Documento de otro tipo', 'Documento {n}', 'Página {n}', '{n} páginas', 'Mover hacia delante', 'Mover hacia atrás', 'Girar', 'Quitar', 'Aquí no es posible la vista previa. La consulta puede abrir la imagen.', 'La imagen se está preparando. Espere un momento.', 'Este archivo no se puede abrir. Se admiten fotos y PDF.', 'Este PDF está protegido con contraseña. Fotografíe las páginas en su lugar.', 'Este archivo es demasiado grande (máximo {n} MB).', 'Aquí no cabe más. Traiga el resto a la cita.', 'Los documentos se envían cifrados: {p} %', 'El envío se ha interrumpido. Toque de nuevo “{w}”. Lo ya enviado se conserva.', 'Fotografíe recto desde arriba, con buena luz y sin sombras.']
  };
  Object.keys(DOKWOERTER).forEach(function (c) { DOKFOLGE.forEach(function (k, i) { WOERTER[c]['f_' + k] = DOKWOERTER[c][i]; }); });
  /** Zwischenspeichern (m_…, merken) und Angaben zur Person am festen Link (s_…); Reihenfolge wie MERKFOLGE. */
  var MERKFOLGE = 'merken m_loeschen m_sicher m_da m_da_ohne m_weiter m_falsch s_schon s_neu s_wer s_angaben s_hinweis s_vorname s_nachname s_geb s_geschlecht s_w s_m s_d s_strasse s_plz s_ort s_handy s_email s_freiwillig s_vers s_gesetzlich s_privat s_fehlt'.split(' ');
  var MERKWOERTER = {
    de: ['Sie können später weitermachen.', 'Angaben auf diesem Handy löschen', 'Wirklich löschen?', 'Sie haben schon angefangen. Geben Sie Ihr Geburtsdatum ein, dann geht es dort weiter.', 'Sie haben schon angefangen.', 'Weitermachen', 'Das Geburtsdatum passt nicht zu den gespeicherten Angaben.', 'Waren Sie schon einmal bei uns in Behandlung?', 'Nein, ich bin neu', 'Wer sind Sie?', 'Ihre Angaben', 'Füllen Sie den Bogen für jemand anderen aus, zum Beispiel für Ihr Kind? Dann bitte dessen Angaben.', 'Vorname', 'Nachname', 'Geburtsdatum', 'Geschlecht', 'weiblich', 'männlich', 'divers', 'Straße und Hausnummer', 'Postleitzahl', 'Ort', 'Handynummer', 'E-Mail-Adresse', 'freiwillig', 'Wie sind Sie versichert?', 'Gesetzlich', 'Privat', 'Bitte noch ausfüllen: {f}'],
    en: ['You can continue later.', 'Delete my answers from this phone', 'Really delete?', 'You have already started. Enter your date of birth to continue where you left off.', 'You have already started.', 'Continue', 'The date of birth does not match the saved answers.', 'Have you been treated at our practice before?', 'No, I am new', 'Who are you?', 'Your details', 'Are you filling this in for someone else, for example your child? Then please enter their details.', 'First name', 'Last name', 'Date of birth', 'Sex', 'female', 'male', 'diverse', 'Street and house number', 'Postcode', 'Town', 'Mobile number', 'Email address', 'optional', 'What kind of health insurance do you have?', 'Statutory', 'Private', 'Please also fill in: {f}'],
    tr: ['Daha sonra devam edebilirsiniz.', 'Bilgilerimi bu telefondan sil', 'Gerçekten silinsin mi?', 'Zaten başladınız. Kaldığınız yerden devam etmek için doğum tarihinizi girin.', 'Zaten başladınız.', 'Devam et', 'Doğum tarihi kayıtlı bilgilerle eşleşmiyor.', 'Daha önce muayenehanemizde tedavi gördünüz mü?', 'Hayır, yeniyim', 'Kimsiniz?', 'Bilgileriniz', 'Formu başka biri için, örneğin çocuğunuz için mi dolduruyorsunuz? O zaman lütfen onun bilgilerini girin.', 'Ad', 'Soyad', 'Doğum tarihi', 'Cinsiyet', 'kadın', 'erkek', 'diğer', 'Sokak ve kapı numarası', 'Posta kodu', 'Şehir', 'Cep telefonu numarası', 'E-posta adresi', 'isteğe bağlı', 'Sağlık sigortanız nasıl?', 'Yasal', 'Özel', 'Lütfen şunu da doldurun: {f}'],
    ar: ['يمكنك المتابعة لاحقًا.', 'حذف بياناتي من هذا الهاتف', 'هل تريد الحذف فعلًا؟', 'لقد بدأت بالفعل. أدخل تاريخ ميلادك للمتابعة من حيث توقفت.', 'لقد بدأت بالفعل.', 'متابعة', 'تاريخ الميلاد لا يطابق البيانات المحفوظة.', 'هل سبق أن تلقيت العلاج في عيادتنا؟', 'لا، أنا جديد', 'من أنت؟', 'بياناتك', 'هل تملأ الاستمارة عن شخص آخر، طفلك مثلًا؟ إذن يرجى إدخال بياناته.', 'الاسم الأول', 'اسم العائلة', 'تاريخ الميلاد', 'الجنس', 'أنثى', 'ذكر', 'آخر', 'الشارع ورقم المنزل', 'الرمز البريدي', 'المدينة', 'رقم الهاتف المحمول', 'البريد الإلكتروني', 'اختياري', 'ما نوع تأمينك الصحي؟', 'حكومي', 'خاص', 'يرجى أيضًا ملء: {f}'],
    ru: ['Вы можете продолжить позже.', 'Удалить мои данные с этого телефона', 'Действительно удалить?', 'Вы уже начали. Введите дату рождения, чтобы продолжить с того же места.', 'Вы уже начали.', 'Продолжить', 'Дата рождения не совпадает с сохранёнными данными.', 'Вы уже лечились у нас?', 'Нет, я здесь впервые', 'Кто Вы?', 'Ваши данные', 'Вы заполняете анкету за другого человека, например за ребёнка? Тогда укажите его данные.', 'Имя', 'Фамилия', 'Дата рождения', 'Пол', 'женский', 'мужской', 'другой', 'Улица и номер дома', 'Почтовый индекс', 'Город', 'Номер мобильного телефона', 'Адрес электронной почты', 'необязательно', 'Как Вы застрахованы?', 'Государственная страховка', 'Частная страховка', 'Пожалуйста, заполните: {f}'],
    uk: ['Ви можете продовжити пізніше.', 'Видалити мої дані з цього телефону', 'Справді видалити?', 'Ви вже почали. Введіть дату народження, щоб продовжити з того самого місця.', 'Ви вже почали.', 'Продовжити', 'Дата народження не збігається зі збереженими даними.', 'Ви вже лікувалися у нас?', 'Ні, я тут уперше', 'Хто Ви?', 'Ваші дані', 'Ви заповнюєте анкету за іншу людину, наприклад за дитину? Тоді вкажіть її дані.', 'Ім’я', 'Прізвище', 'Дата народження', 'Стать', 'жіноча', 'чоловіча', 'інша', 'Вулиця та номер будинку', 'Поштовий індекс', 'Місто', 'Номер мобільного телефону', 'Адреса електронної пошти', 'необов’язково', 'Як Ви застраховані?', 'Державне страхування', 'Приватне страхування', 'Будь ласка, заповніть: {f}'],
    pl: ['Można dokończyć później.', 'Usuń moje dane z tego telefonu', 'Na pewno usunąć?', 'Formularz jest już rozpoczęty. Proszę podać datę urodzenia, aby kontynuować od tego miejsca.', 'Formularz jest już rozpoczęty.', 'Kontynuuj', 'Data urodzenia nie zgadza się z zapisanymi danymi.', 'Czy był(a) już Pan/Pani u nas leczony(-a)?', 'Nie, jestem tu pierwszy raz', 'Kim Pan/Pani jest?', 'Pana/Pani dane', 'Wypełnia Pan/Pani formularz za inną osobę, na przykład za dziecko? Wtedy proszę podać jej dane.', 'Imię', 'Nazwisko', 'Data urodzenia', 'Płeć', 'kobieta', 'mężczyzna', 'inna', 'Ulica i numer domu', 'Kod pocztowy', 'Miejscowość', 'Numer telefonu komórkowego', 'Adres e-mail', 'dobrowolnie', 'Jakie ma Pan/Pani ubezpieczenie?', 'Ustawowe', 'Prywatne', 'Proszę jeszcze uzupełnić: {f}'],
    ro: ['Puteți continua mai târziu.', 'Șterge datele mele de pe acest telefon', 'Sigur ștergeți?', 'Ați început deja. Introduceți data nașterii pentru a continua de unde ați rămas.', 'Ați început deja.', 'Continuați', 'Data nașterii nu corespunde cu datele salvate.', 'Ați mai fost tratat(ă) la noi?', 'Nu, sunt pacient nou', 'Cine sunteți?', 'Datele dumneavoastră', 'Completați formularul pentru altcineva, de exemplu pentru copilul dumneavoastră? Atunci introduceți datele acelei persoane.', 'Prenume', 'Nume', 'Data nașterii', 'Sex', 'feminin', 'masculin', 'altul', 'Strada și numărul', 'Cod poștal', 'Localitate', 'Număr de telefon mobil', 'Adresă de e-mail', 'opțional', 'Ce fel de asigurare de sănătate aveți?', 'Publică', 'Privată', 'Vă rugăm să completați și: {f}'],
    fr: ['Vous pourrez continuer plus tard.', 'Effacer mes réponses de ce téléphone', 'Vraiment effacer ?', 'Vous avez déjà commencé. Saisissez votre date de naissance pour reprendre où vous en étiez.', 'Vous avez déjà commencé.', 'Continuer', 'La date de naissance ne correspond pas aux réponses enregistrées.', 'Avez-vous déjà été soigné(e) chez nous ?', 'Non, je suis nouveau/nouvelle', 'Qui êtes-vous ?', 'Vos coordonnées', 'Remplissez-vous ce questionnaire pour une autre personne, par exemple votre enfant ? Indiquez alors ses coordonnées.', 'Prénom', 'Nom', 'Date de naissance', 'Sexe', 'féminin', 'masculin', 'autre', 'Rue et numéro', 'Code postal', 'Ville', 'Numéro de portable', 'Adresse e-mail', 'facultatif', 'Comment êtes-vous assuré(e) ?', 'Assurance publique', 'Assurance privée', 'Veuillez encore remplir : {f}'],
    it: ['Può continuare più tardi.', 'Cancella i miei dati da questo telefono', 'Cancellare davvero?', 'Ha già iniziato. Inserisca la data di nascita per continuare da dove era rimasto/a.', 'Ha già iniziato.', 'Continua', 'La data di nascita non corrisponde ai dati salvati.', 'È già stato/a in cura da noi?', 'No, è la prima volta', 'Chi è Lei?', 'I suoi dati', 'Compila il questionario per un’altra persona, ad esempio per suo figlio? Allora inserisca i dati di quella persona.', 'Nome', 'Cognome', 'Data di nascita', 'Sesso', 'femminile', 'maschile', 'altro', 'Via e numero civico', 'CAP', 'Città', 'Numero di cellulare', 'Indirizzo e-mail', 'facoltativo', 'Che tipo di assicurazione sanitaria ha?', 'Pubblica', 'Privata', 'Compili ancora: {f}'],
    es: ['Puede continuar más tarde.', 'Borrar mis datos de este teléfono', '¿Borrar de verdad?', 'Ya ha empezado. Introduzca su fecha de nacimiento para continuar donde lo dejó.', 'Ya ha empezado.', 'Continuar', 'La fecha de nacimiento no coincide con los datos guardados.', '¿Ha sido tratado/a alguna vez en nuestra consulta?', 'No, es la primera vez', '¿Quién es usted?', 'Sus datos', '¿Rellena el cuestionario para otra persona, por ejemplo para su hijo? Entonces indique los datos de esa persona.', 'Nombre', 'Apellidos', 'Fecha de nacimiento', 'Sexo', 'femenino', 'masculino', 'otro', 'Calle y número', 'Código postal', 'Ciudad', 'Número de móvil', 'Correo electrónico', 'opcional', '¿Qué tipo de seguro médico tiene?', 'Público', 'Privado', 'Rellene también: {f}']
  };
  Object.keys(MERKWOERTER).forEach(function (c) { MERKFOLGE.forEach(function (k, i) { WOERTER[c][k] = MERKWOERTER[c][i]; }); });
  /** Schon Festgelegtes nur bestätigen (b_…); Reihenfolge wie BEKANNTFOLGE. */
  var BEKANNTFOLGE = 'b_titel b_hinweis b_aendern b_bestaetigt b_email b_sms b_erinnerung b_rechnung b_abrechnung'.split(' ');
  var BEKANNTWOERTER = {
    de: ['Bei uns gespeichert', 'Stimmt das noch? Dann tippen Sie einfach auf „{w}“.', 'Ändern', 'bestätigt', 'Unterlagen und Rechnungen per E-Mail', 'Nachrichten per SMS', 'Erinnerungen per SMS oder E-Mail', 'Rechnungen', 'Abrechnung über die PVS'],
    en: ['What we have on file', 'Is this still correct? Then simply tap “{w}”.', 'Change', 'confirmed', 'Documents and invoices by email', 'Messages by text message (SMS)', 'Reminders by text message or email', 'Invoices', 'Billing through the PVS (private medical billing service)'],
    tr: ['Bizde kayıtlı olanlar', 'Hâlâ doğru mu? O zaman “{w}” düğmesine dokunmanız yeterli.', 'Değiştir', 'onaylandı', 'Belgeler ve faturalar e-posta ile', 'SMS ile mesajlar', 'SMS veya e-posta ile hatırlatmalar', 'Faturalar', 'PVS (özel hekim faturalama kurumu) üzerinden faturalama'],
    ar: ['المحفوظ لدينا', 'هل ما زال هذا صحيحًا؟ إذن اضغط ببساطة على «{w}».', 'تغيير', 'تم التأكيد', 'المستندات والفواتير عبر البريد الإلكتروني', 'رسائل عبر SMS', 'تذكيرات عبر SMS أو البريد الإلكتروني', 'الفواتير', 'إصدار الفواتير عبر PVS (هيئة الفوترة الطبية الخاصة)'],
    ru: ['Сохранено у нас', 'Всё ещё верно? Тогда просто нажмите «{w}».', 'Изменить', 'подтверждено', 'Документы и счета по электронной почте', 'Сообщения по СМС', 'Напоминания по СМС или электронной почте', 'Счета', 'Выставление счетов через PVS (частную расчётную службу)'],
    uk: ['Збережено в нас', 'Усе ще правильно? Тоді просто натисніть «{w}».', 'Змінити', 'підтверджено', 'Документи та рахунки електронною поштою', 'Повідомлення через СМС', 'Нагадування через СМС або електронну пошту', 'Рахунки', 'Виставлення рахунків через PVS (приватну розрахункову службу)'],
    pl: ['Zapisane u nas', 'Czy to nadal aktualne? Wystarczy nacisnąć „{w}”.', 'Zmień', 'potwierdzono', 'Dokumenty i rachunki e-mailem', 'Wiadomości SMS', 'Przypomnienia SMS-em lub e-mailem', 'Rachunki', 'Rozliczenie przez PVS (prywatne biuro rozliczeń lekarskich)'],
    ro: ['Înregistrat la noi', 'Mai este corect? Atunci apăsați pur și simplu pe „{w}”.', 'Modificați', 'confirmat', 'Documente și facturi prin e-mail', 'Mesaje prin SMS', 'Mementouri prin SMS sau e-mail', 'Facturi', 'Facturare prin PVS (serviciul privat de decontare medicală)'],
    fr: ['Enregistré chez nous', 'Est-ce toujours exact ? Appuyez simplement sur « {w} ».', 'Modifier', 'confirmé', 'Documents et factures par e-mail', 'Messages par SMS', 'Rappels par SMS ou e-mail', 'Factures', 'Facturation par la PVS (organisme de facturation médicale privée)'],
    it: ['Salvato da noi', 'È ancora corretto? Allora tocchi semplicemente «{w}».', 'Modifica', 'confermato', 'Documenti e fatture via e-mail', 'Messaggi via SMS', 'Promemoria via SMS o e-mail', 'Fatture', 'Fatturazione tramite la PVS (ufficio di fatturazione medica privata)'],
    es: ['Guardado en nuestra consulta', '¿Sigue siendo correcto? Entonces pulse simplemente «{w}».', 'Cambiar', 'confirmado', 'Documentos y facturas por correo electrónico', 'Mensajes por SMS', 'Recordatorios por SMS o correo electrónico', 'Facturas', 'Facturación a través de la PVS (servicio privado de facturación médica)']
  };
  Object.keys(BEKANNTWOERTER).forEach(function (c) { BEKANNTFOLGE.forEach(function (k, i) { WOERTER[c][k] = BEKANNTWOERTER[c][i]; }); });
  // Kontakt und Einwilligungen auf einer Seite (Bausteine mit seite = 'kontakt', Kontaktseite.php im Praxisserver)
  var KONTAKTFOLGE = 'k_titel k_alles k_mail k_tel'.split(' ');
  var KONTAKTWOERTER = {
    de: ['Kontakt und Einwilligungen', 'Ja, mit allem einverstanden', 'Dafür brauchen wir Ihre E-Mail-Adresse. Bitte oben eintragen oder unten anders wählen.', 'Dafür brauchen wir Ihre Handynummer. Bitte oben eintragen oder unten anders wählen.'],
    en: ['Contact and consent', 'Yes, I agree to everything', 'We need your email address for this. Please enter it above or choose differently below.', 'We need your mobile number for this. Please enter it above or choose differently below.'],
    tr: ['İletişim ve onaylar', 'Evet, hepsini kabul ediyorum', 'Bunun için e-posta adresinize ihtiyacımız var. Lütfen yukarıya yazın veya aşağıda farklı seçin.', 'Bunun için cep telefonu numaranıza ihtiyacımız var. Lütfen yukarıya yazın veya aşağıda farklı seçin.'],
    ar: ['بيانات الاتصال والموافقات', 'نعم، أوافق على كل شيء', 'نحتاج لذلك إلى بريدك الإلكتروني. يرجى إدخاله أعلاه أو اختيار إجابة أخرى أدناه.', 'نحتاج لذلك إلى رقم هاتفك المحمول. يرجى إدخاله أعلاه أو اختيار إجابة أخرى أدناه.'],
    ru: ['Контакты и согласия', 'Да, я со всем согласен (согласна)', 'Для этого нам нужен ваш адрес электронной почты. Укажите его выше или выберите ниже другой ответ.', 'Для этого нам нужен номер вашего мобильного телефона. Укажите его выше или выберите ниже другой ответ.'],
    uk: ['Контакти та згоди', 'Так, я з усім погоджуюся', 'Для цього нам потрібна ваша електронна адреса. Вкажіть її вище або виберіть нижче іншу відповідь.', 'Для цього нам потрібен номер вашого мобільного телефону. Вкажіть його вище або виберіть нижче іншу відповідь.'],
    pl: ['Kontakt i zgody', 'Tak, zgadzam się na wszystko', 'Do tego potrzebujemy Państwa adresu e-mail. Proszę wpisać go powyżej lub wybrać poniżej inną odpowiedź.', 'Do tego potrzebujemy Państwa numeru telefonu komórkowego. Proszę wpisać go powyżej lub wybrać poniżej inną odpowiedź.'],
    ro: ['Contact și acorduri', 'Da, sunt de acord cu tot', 'Pentru aceasta avem nevoie de adresa dvs. de e-mail. Introduceți-o mai sus sau alegeți altceva mai jos.', 'Pentru aceasta avem nevoie de numărul dvs. de mobil. Introduceți-l mai sus sau alegeți altceva mai jos.'],
    fr: ['Coordonnées et consentements', 'Oui, j’accepte tout', 'Pour cela, nous avons besoin de votre adresse e-mail. Veuillez l’indiquer ci-dessus ou choisir autrement ci-dessous.', 'Pour cela, nous avons besoin de votre numéro de portable. Veuillez l’indiquer ci-dessus ou choisir autrement ci-dessous.'],
    it: ['Contatti e consensi', 'Sì, acconsento a tutto', 'Per questo ci serve il Suo indirizzo e-mail. Lo inserisca sopra oppure scelga diversamente sotto.', 'Per questo ci serve il Suo numero di cellulare. Lo inserisca sopra oppure scelga diversamente sotto.'],
    es: ['Contacto y consentimientos', 'Sí, acepto todo', 'Para ello necesitamos su correo electrónico. Indíquelo arriba o elija otra opción abajo.', 'Para ello necesitamos su número de móvil. Indíquelo arriba o elija otra opción abajo.']
  };
  Object.keys(KONTAKTWOERTER).forEach(function (c) { KONTAKTFOLGE.forEach(function (k, i) { WOERTER[c][k] = KONTAKTWOERTER[c][i]; }); });
  // Stopp-Hinweis gleich nach dem Antippen eines Warnzeichens (Baustein-Feld stopp, Warnzeichen::stopp im Praxisserver); am Tablet der Praxis ohne Anruf-Knopf
  var STOPPFOLGE = 'st_112 st_112_knopf st_heute st_heute_knopf st_tablet'.split(' ');
  var STOPPWOERTER = {
    de: ['Bitte nicht weiter ausfüllen. Rufen Sie jetzt 112 an.', '112 anrufen', 'Bitte rufen Sie noch heute in der Praxis an. Außerhalb der Sprechzeit: 116117.', '116117 anrufen', 'Bitte sagen Sie sofort dem Praxisteam Bescheid.'],
    en: ['Please stop filling in this form. Call 112 now.', 'Call 112', 'Please call the practice today. Outside opening hours: 116117.', 'Call 116117', 'Please tell the practice team immediately.'],
    tr: ['Lütfen formu doldurmayı bırakın. Hemen 112’yi arayın.', '112’yi ara', 'Lütfen bugün muayenehaneyi arayın. Çalışma saatleri dışında: 116117.', '116117’yi ara', 'Lütfen hemen muayenehane ekibine haber verin.'],
    ar: ['يرجى التوقف عن تعبئة الاستبيان. اتصل الآن بالرقم 112.', 'اتصل بالرقم 112', 'يرجى الاتصال بالعيادة اليوم. خارج أوقات الدوام: 116117.', 'اتصل بالرقم 116117', 'يرجى إبلاغ فريق العيادة فورًا.'],
    ru: ['Пожалуйста, не заполняйте дальше. Позвоните сейчас по номеру 112.', 'Позвонить 112', 'Пожалуйста, позвоните в практику сегодня. В нерабочее время: 116117.', 'Позвонить 116117', 'Пожалуйста, сразу сообщите сотрудникам практики.'],
    uk: ['Будь ласка, не заповнюйте далі. Зателефонуйте зараз за номером 112.', 'Зателефонувати 112', 'Будь ласка, зателефонуйте до практики сьогодні. У неробочий час: 116117.', 'Зателефонувати 116117', 'Будь ласка, одразу повідомте працівників практики.'],
    pl: ['Proszę nie wypełniać dalej. Proszę teraz zadzwonić pod numer 112.', 'Zadzwoń: 112', 'Proszę zadzwonić do gabinetu jeszcze dzisiaj. Poza godzinami przyjęć: 116117.', 'Zadzwoń: 116117', 'Proszę natychmiast powiadomić personel gabinetu.'],
    ro: ['Vă rugăm să nu completați mai departe. Sunați acum la 112.', 'Sunați la 112', 'Vă rugăm să sunați astăzi la cabinet. În afara programului: 116117.', 'Sunați la 116117', 'Vă rugăm să anunțați imediat personalul cabinetului.'],
    fr: ['Veuillez ne pas continuer à remplir. Appelez maintenant le 112.', 'Appeler le 112', 'Veuillez appeler le cabinet aujourd’hui. En dehors des heures d’ouverture : 116117.', 'Appeler le 116117', 'Veuillez prévenir immédiatement l’équipe du cabinet.'],
    it: ['Non continui a compilare. Chiami subito il 112.', 'Chiama il 112', 'Chiami lo studio oggi stesso. Fuori dall’orario di apertura: 116117.', 'Chiama il 116117', 'Avvisi subito il personale dello studio.'],
    es: ['No siga rellenando. Llame ahora al 112.', 'Llamar al 112', 'Llame hoy mismo a la consulta. Fuera del horario de atención: 116117.', 'Llamar al 116117', 'Avise de inmediato al equipo de la consulta.']
  };
  Object.keys(STOPPWOERTER).forEach(function (c) { STOPPFOLGE.forEach(function (k, i) { WOERTER[c][k] = STOPPWOERTER[c][i]; }); });
  /** Vor dem Geburtsdatum (g_…): neutral, ohne jeden Hinweis auf den Inhalt. */
  var NEUTRAL = {
    de: ['Fragebogen Ihrer Praxis', 'Das Geburtsdatum hat fünfmal nicht gepasst. Die gespeicherten Angaben auf diesem Handy sind gelöscht. Bitte beginnen Sie neu.'],
    en: ['Questionnaire from your practice', 'The date of birth did not match five times. The answers saved on this phone have been deleted. Please start again.'],
    tr: ['Muayenehanenizin anketi', 'Doğum tarihi beş kez eşleşmedi. Bu telefonda kayıtlı bilgiler silindi. Lütfen baştan başlayın.'],
    ar: ['استبيان من عيادتك', 'لم يتطابق تاريخ الميلاد خمس مرات. تم حذف البيانات المحفوظة على هذا الهاتف. يرجى البدء من جديد.'],
    ru: ['Анкета вашей практики', 'Дата рождения не совпала пять раз. Данные, сохранённые на этом телефоне, удалены. Пожалуйста, начните заново.'],
    uk: ['Анкета вашої практики', 'Дата народження не збіглася п’ять разів. Дані, збережені на цьому телефоні, видалено. Будь ласка, почніть знову.'],
    pl: ['Ankieta z Państwa przychodni', 'Data urodzenia nie zgadzała się pięć razy. Dane zapisane na tym telefonie zostały usunięte. Proszę zacząć od nowa.'],
    ro: ['Chestionar de la cabinetul dvs.', 'Data nașterii nu a corespuns de cinci ori. Datele salvate pe acest telefon au fost șterse. Vă rugăm să începeți din nou.'],
    fr: ['Questionnaire de votre cabinet', 'La date de naissance ne correspondait pas, cinq fois de suite. Les réponses enregistrées sur ce téléphone ont été effacées. Veuillez recommencer.'],
    it: ['Questionario del suo studio medico', 'La data di nascita non corrispondeva per cinque volte. I dati salvati su questo telefono sono stati cancellati. Inizi di nuovo.'],
    es: ['Cuestionario de su consulta', 'La fecha de nacimiento no coincidió cinco veces. Los datos guardados en este teléfono se han borrado. Empiece de nuevo.']
  };
  Object.keys(NEUTRAL).forEach(function (c) { WOERTER[c].g_titel = NEUTRAL[c][0]; WOERTER[c].g_zu_oft = NEUTRAL[c][1]; });
  /** Sperre mit dem Geburtsdatum: passt nicht | nach fünf Versuchen | Knopf mit der Nummer der Praxis | während der Prüfung. */
  var SPERRE = {
    de: ['Dieses Geburtsdatum passt nicht. Bitte prüfen Sie Ihre Eingabe. Gefragt ist die Person, für die der Fragebogen ist – zum Beispiel Ihr Kind.', 'Bitte rufen Sie die Praxis an: Vielleicht steht dort ein anderes Geburtsdatum. Der Link gilt weiter, Sie können es auch noch einmal versuchen.', 'Praxis anrufen: {nr}', 'Einen Moment …'],
    en: ['This date of birth does not match. Please check what you entered. It must be that of the person the questionnaire is for – your child, for example.', 'Please call the practice: they may have a different date of birth on file. The link stays valid, and you can also try again.', 'Call the practice: {nr}', 'One moment …'],
    tr: ['Bu doğum tarihi eşleşmiyor. Lütfen girişinizi kontrol edin. Anketin ait olduğu kişinin (örneğin çocuğunuzun) doğum tarihi gerekir.', 'Lütfen muayenehaneyi arayın: Orada farklı bir doğum tarihi kayıtlı olabilir. Bağlantı geçerli kalır, tekrar da deneyebilirsiniz.', 'Muayenehaneyi arayın: {nr}', 'Bir saniye …'],
    ar: ['تاريخ الميلاد هذا غير مطابق. يرجى التحقق من الإدخال. المطلوب هو تاريخ ميلاد الشخص المعني بالاستبيان، مثل طفلك.', 'يرجى الاتصال بالعيادة: ربما يكون تاريخ الميلاد المسجل لديها مختلفًا. يبقى الرابط صالحًا ويمكنك المحاولة مرة أخرى.', 'الاتصال بالعيادة: {nr}', 'لحظة من فضلك …'],
    ru: ['Эта дата рождения не совпадает. Пожалуйста, проверьте ввод. Нужна дата рождения того, для кого предназначена анкета, – например, вашего ребёнка.', 'Пожалуйста, позвоните в практику: возможно, там указана другая дата рождения. Ссылка остаётся действительной, вы можете попробовать ещё раз.', 'Позвонить в практику: {nr}', 'Одну минуту …'],
    uk: ['Ця дата народження не збігається. Будь ласка, перевірте введене. Потрібна дата народження того, для кого анкета, – наприклад, вашої дитини.', 'Будь ласка, зателефонуйте до практики: можливо, там записана інша дата народження. Посилання залишається дійсним, ви можете спробувати ще раз.', 'Зателефонувати до практики: {nr}', 'Хвилинку …'],
    pl: ['Ta data urodzenia się nie zgadza. Proszę sprawdzić wpis. Chodzi o datę urodzenia osoby, której dotyczy ankieta – na przykład dziecka.', 'Proszę zadzwonić do przychodni: być może jest tam zapisana inna data urodzenia. Link pozostaje ważny, można też spróbować ponownie.', 'Zadzwoń do przychodni: {nr}', 'Chwileczkę …'],
    ro: ['Această dată a nașterii nu corespunde. Vă rugăm să verificați. Este necesară data nașterii persoanei pentru care este chestionarul, de exemplu a copilului dvs.', 'Vă rugăm să sunați la cabinet: poate este înregistrată o altă dată a nașterii. Linkul rămâne valabil, puteți încerca din nou.', 'Sunați la cabinet: {nr}', 'Un moment …'],
    fr: ['Cette date de naissance ne correspond pas. Veuillez vérifier votre saisie. Il s’agit de la personne concernée par le questionnaire, par exemple votre enfant.', 'Veuillez appeler le cabinet : une autre date de naissance y est peut-être enregistrée. Le lien reste valable, vous pouvez aussi réessayer.', 'Appeler le cabinet : {nr}', 'Un instant …'],
    it: ['Questa data di nascita non corrisponde. Verifichi quanto inserito. Serve la data di nascita della persona a cui è destinato il questionario, ad esempio suo figlio.', 'Chiami lo studio: forse lì è registrata un’altra data di nascita. Il link resta valido, può anche riprovare.', 'Chiamare lo studio: {nr}', 'Un momento …'],
    es: ['Esta fecha de nacimiento no coincide. Compruebe lo que ha introducido. Debe ser la de la persona a la que va dirigido el cuestionario, por ejemplo su hijo.', 'Llame a la consulta: quizá figure allí otra fecha de nacimiento. El enlace sigue siendo válido y también puede volver a intentarlo.', 'Llamar a la consulta: {nr}', 'Un momento …']
  };
  Object.keys(SPERRE).forEach(function (c) { ['g_falsch', 'g_anrufen', 'g_nummer', 'g_moment'].forEach(function (k, i) { WOERTER[c][k] = SPERRE[c][i]; }); });
  /** Datum in der Praxis geändert, das Angefangene geht nicht mehr auf | Browser kann den Schlüssel nicht berechnen | dann im Kasten mit der Nummer. */
  var SPERRE_SELTEN = {
    de: ['Bitte beginnen Sie noch einmal von vorn. In der Praxis wurde das Geburtsdatum geändert, deshalb lassen sich Ihre ersten Angaben auf diesem Handy nicht mehr öffnen.', 'Ihr Browser kann diesen Fragebogen leider nicht öffnen. An Ihrem Geburtsdatum liegt es nicht.', 'Bitte rufen Sie die Praxis an oder öffnen Sie den Link in einem anderen Browser.'],
    en: ['Please start again from the beginning. The practice has changed the date of birth, so your first answers on this phone can no longer be opened.', 'Unfortunately, your browser cannot open this questionnaire. Your date of birth is not the problem.', 'Please call the practice or open the link in a different browser.'],
    tr: ['Lütfen baştan başlayın. Muayenehanede doğum tarihi değiştirildi; bu yüzden bu telefondaki ilk bilgileriniz artık açılamıyor.', 'Tarayıcınız bu anketi maalesef açamıyor. Sorun doğum tarihiniz değil.', 'Lütfen muayenehaneyi arayın veya bağlantıyı başka bir tarayıcıda açın.'],
    ar: ['يرجى البدء من جديد. تم تغيير تاريخ الميلاد في العيادة، ولذلك لم يعد من الممكن فتح إجاباتك الأولى على هذا الهاتف.', 'للأسف لا يستطيع متصفحك فتح هذا الاستبيان. المشكلة ليست في تاريخ ميلادك.', 'يرجى الاتصال بالعيادة أو فتح الرابط في متصفح آخر.'],
    ru: ['Пожалуйста, начните заново. В практике изменили дату рождения, поэтому ваши первые ответы на этом телефоне больше нельзя открыть.', 'К сожалению, ваш браузер не может открыть эту анкету. Дело не в дате рождения.', 'Пожалуйста, позвоните в практику или откройте ссылку в другом браузере.'],
    uk: ['Будь ласка, почніть спочатку. У практиці змінили дату народження, тому ваші перші відповіді на цьому телефоні більше не можна відкрити.', 'На жаль, ваш браузер не може відкрити цю анкету. Справа не в даті народження.', 'Будь ласка, зателефонуйте до практики або відкрийте посилання в іншому браузері.'],
    pl: ['Proszę zacząć od nowa. W przychodni zmieniono datę urodzenia, dlatego pierwszych odpowiedzi na tym telefonie nie można już otworzyć.', 'Niestety ta przeglądarka nie może otworzyć ankiety. Problemem nie jest data urodzenia.', 'Proszę zadzwonić do przychodni lub otworzyć link w innej przeglądarce.'],
    ro: ['Vă rugăm să începeți din nou. Cabinetul a modificat data nașterii, de aceea primele răspunsuri de pe acest telefon nu mai pot fi deschise.', 'Din păcate, browserul dvs. nu poate deschide acest chestionar. Problema nu este data nașterii.', 'Vă rugăm să sunați la cabinet sau să deschideți linkul în alt browser.'],
    fr: ['Veuillez recommencer depuis le début. Le cabinet a modifié la date de naissance ; vos premières réponses sur ce téléphone ne peuvent donc plus être ouvertes.', 'Malheureusement, votre navigateur ne peut pas ouvrir ce questionnaire. Votre date de naissance n’est pas en cause.', 'Veuillez appeler le cabinet ou ouvrir le lien dans un autre navigateur.'],
    it: ['La preghiamo di ricominciare da capo. Lo studio ha modificato la data di nascita, perciò le Sue prime risposte su questo telefono non si possono più aprire.', 'Purtroppo il Suo browser non può aprire questo questionario. Il problema non è la data di nascita.', 'Chiami lo studio o apra il link in un altro browser.'],
    es: ['Empiece de nuevo desde el principio. La consulta ha cambiado la fecha de nacimiento, por eso sus primeras respuestas en este teléfono ya no se pueden abrir.', 'Lamentablemente, su navegador no puede abrir este cuestionario. El problema no es su fecha de nacimiento.', 'Llame a la consulta o abra el enlace en otro navegador.']
  };
  Object.keys(SPERRE_SELTEN).forEach(function (c) { ['g_vorn', 'g_browser', 'g_browser_ruf'].forEach(function (k, i) { WOERTER[c][k] = SPERRE_SELTEN[c][i]; }); });
  /** Bogen mit anrede = 'du' (Anmeldung zur Lehrpraxis): deutsche Bedienwörter in Du-Form; was hier fehlt, enthält keine Anrede. */
  var DUWOERTER = {
    geb: 'Zur Sicherheit: dein Geburtsdatum', geb_fehlt: 'Bitte dein Geburtsdatum eingeben.', schloss: 'Deine Angaben werden auf diesem Gerät verschlüsselt. Nur die Praxis kann sie lesen.',
    pruefen: 'Bitte prüfe deine Angaben', bw_frage: 'Wie zufrieden bist du mit uns?', danke_text: 'Deine Angaben sind verschlüsselt bei der Praxis angekommen. Du kannst dieses Fenster jetzt schließen.',
    f_dokumente: 'Unterlagen für deinen Termin', f_d_was_fehlt: 'Bitte wähle bei jedem Dokument, was es ist.', f_d_kennwort: 'Diese PDF ist mit einem Kennwort geschützt. Bitte fotografiere stattdessen die Seiten.',
    f_d_viel: 'Mehr passt hier nicht hinein. Den Rest bring bitte zum Termin mit.', f_d_fehler: 'Die Übertragung wurde unterbrochen. Bitte tippe noch einmal auf „{w}“. Was schon übertragen ist, bleibt erhalten.',
    pflicht: 'Bitte beantworte diese Frage.', einleitung: 'Bitte beantworte die folgenden Fragen. Du kannst jederzeit zurückgehen.', sonstiges_fehlt: 'Bitte schreib kurz, was zutrifft.',
    f_jahre_frueher: 'Wie viele Jahre hast du geraucht?', f_seit: 'Vor wie vielen Jahren hast du aufgehört?', f_rauchen: 'Rauchst du?', f_koerper: 'Wie groß und wie schwer bist du?',
    merken: 'Du kannst später weitermachen.', m_da: 'Du hast schon angefangen. Gib dein Geburtsdatum ein, dann geht es dort weiter.', m_da_ohne: 'Du hast schon angefangen.',
    s_schon: 'Warst du schon einmal bei uns in Behandlung?', s_wer: 'Wer bist du?', s_angaben: 'Deine Angaben',
    s_hinweis: 'Füllst du den Bogen für jemand anderen aus, zum Beispiel für dein Kind? Dann bitte dessen Angaben.', s_vers: 'Wie bist du versichert?',
    b_hinweis: 'Stimmt das noch? Dann tippe einfach auf „{w}“.', k_mail: 'Dafür brauchen wir deine E-Mail-Adresse. Bitte oben eintragen oder unten anders wählen.',
    k_tel: 'Dafür brauchen wir deine Handynummer. Bitte oben eintragen oder unten anders wählen.',
    st_112: 'Bitte nicht weiter ausfüllen. Ruf jetzt 112 an.', st_heute: 'Bitte ruf noch heute in der Praxis an. Außerhalb der Sprechzeit: 116117.', st_tablet: 'Bitte sag sofort dem Praxisteam Bescheid.',
    g_titel: 'Fragebogen deiner Praxis', g_zu_oft: 'Das Geburtsdatum hat fünfmal nicht gepasst. Die gespeicherten Angaben auf diesem Handy sind gelöscht. Bitte beginne neu.',
    g_falsch: 'Dieses Geburtsdatum passt nicht. Bitte prüfe deine Eingabe. Gefragt ist die Person, für die der Fragebogen ist.', g_anrufen: 'Bitte ruf die Praxis an: Vielleicht steht dort ein anderes Geburtsdatum. Der Link gilt weiter, du kannst es auch noch einmal versuchen.',
    g_vorn: 'Bitte beginne noch einmal von vorn. In der Praxis wurde das Geburtsdatum geändert, deshalb lassen sich deine ersten Angaben auf diesem Handy nicht mehr öffnen.',
    g_browser: 'Dein Browser kann diesen Fragebogen leider nicht öffnen. An deinem Geburtsdatum liegt es nicht.', g_browser_ruf: 'Bitte ruf die Praxis an oder öffne den Link in einem anderen Browser.'
  };
  var DU = false;
  function anredeSetzen(bogen) { DU = !!bogen && bogen.anrede === 'du'; }
  var SCHRITT = {de: 'Schritt {n} von {m}', en: 'Step {n} of {m}', tr: 'Adım {n} / {m}', ar: 'الخطوة {n} من {m}', ru: 'Шаг {n} из {m}', uk: 'Крок {n} з {m}', pl: 'Krok {n} z {m}',
    ro: 'Pasul {n} din {m}', fr: 'Étape {n} sur {m}', it: 'Passaggio {n} di {m}', es: 'Paso {n} de {m}'};
  Object.keys(SCHRITT).forEach(function (c) { WOERTER[c].schritt = SCHRITT[c]; });
  var SP = 'de';
  function t(k, werte) {
    var s = (DU && SP === 'de' && DUWOERTER[k]) || (WOERTER[SP] || WOERTER.de)[k] || WOERTER.de[k] || k;
    Object.keys(werte || {}).forEach(function (w) { s = s.split('{' + w + '}').join(werte[w]); });
    return s;
  }
  function sprachSetzen(code) { SP = WOERTER[code] ? code : 'de'; }
  /** Text eines Bausteins in der gewählten Sprache (Sprachfassung der Praxis), sonst Deutsch. */
  function txt(bogen, b, feld) {
    var sp = SP !== 'de' && bogen && bogen.sprachen && bogen.sprachen[SP];
    var x = sp && sp.bausteine && sp.bausteine[b.id];
    if (x && x[feld]) return x[feld];
    // Übliche Frage eines Fachbausteins ohne Sprachfassung: feste Übersetzung statt Deutsch.
    if (feld === 'frage' && FACH[b.typ] && b.frage === WOERTER.de['f_' + b.typ]) return t('f_' + b.typ);
    return b[feld] || '';
  }
  /** Name des Abschnitts, zu dem die Frage gehört; in anderen Sprachen nur, wenn er übersetzt ist. */
  function abschnitt(bogen, b) {
    if (!b.ab || SP === 'de') return b.ab || '';
    var sp = bogen && bogen.sprachen && bogen.sprachen[SP], x = sp && sp.bausteine && sp.bausteine[b.id];
    return (x && x.ab) || '';
  }
  function optText(bogen, b, i) {
    var sp = SP !== 'de' && bogen && bogen.sprachen && bogen.sprachen[SP];
    var x = sp && sp.bausteine && sp.bausteine[b.id];
    return (x && x.optionen && x.optionen[i]) || ((b.optionen || [])[i] || {}).text || '';
  }

  // ---- Fachbausteine: mehrere Angaben auf einer Karte ----------------------------------------------------------------------
  // Je Typ: leer(w), pruefen(b, w) = Fehlertext oder '', senden(w) = was an die Praxis geht, text(w) = Zeile in der Übersicht,
  // zeigen(k) zeichnet die Karte und liefert die Funktion, die die Antwort liest (text und zeigen kennen auch Baustein und Bogen). Gerechnet (Packungsjahre, BMI) wird nur in der Praxis.
  // k = {b, bogen, wert, seite (Element), setzen(w), weiter() = prüfen und weiter, weiterGehen(), knopfWeiter() = Knopf heißt „Weiter“}
  // Gleiche Grenzen wie Fachbaustein::GRENZEN im Modul.
  var GRENZEN = {zig: [0, 200], jahre: [0, 100], seit: [0, 100], groesse: [50, 250], gewicht: [2, 350]};
  function FACH_STATUS(w) { return typeof w === 'object' && !Array.isArray(w) && typeof w.status === 'string'; }
  /** Eingabe → Zahl (auf eine Nachkommastelle gerundet), NaN = keine Zahl, undefined = leer. Größe in Metern („1,78“) wird zu Zentimetern; die Einheit darf dabeistehen. */
  var EINHEIT = {groesse: /\s*(cm|m|см|м|سم|م)\.?$/i, gewicht: /\s*(kg|kilo|кг|كجم|كغ)\.?$/i};
  function teilZahl(feld, wert) {
    var s = String(wert === undefined || wert === null ? '' : wert).trim().replace(',', '.');
    if (s === '') return undefined;
    if (EINHEIT[feld]) s = s.replace(EINHEIT[feld], '');
    if (feld === 'groesse' && /^[12]\.\d{1,3}$/.test(s)) return Math.round(parseFloat(s) * 1000) / 10;
    return /^\d{1,4}(\.\d{1,3})?$/.test(s) ? Math.round(parseFloat(s) * 10) / 10 : NaN;
  }
  function teilFehler(feld, wert, name) {
    var n = teilZahl(feld, wert);
    if (n === undefined) return '';
    var g = GRENZEN[feld];
    if (isNaN(n)) return name + ': ' + t('zahl');
    if (n < g[0]) return name + ': ' + t('klein', {n: g[0]});
    return n > g[1] ? name + ': ' + t('gross', {n: g[1]}) : '';
  }
  function teilText(n) { return SP === 'en' ? String(n) : String(n).replace('.', ','); }
  /** Zahlenfeld mit Beschriftung und Einheit; Enter geht weiter. */
  function teilFeld(k, name, einheit, wert) {
    var l = el('label', 'feld teil');
    l.appendChild(el('span', '', name));
    var zeile = el('span', 'teil-zeile');
    var i = el('input');
    i.inputMode = 'decimal';
    i.autocomplete = 'off';
    i.maxLength = 10;
    i.value = wert === undefined ? '' : String(wert);
    i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); k.weiter(); } });
    zeile.appendChild(i);
    if (einheit) zeile.appendChild(el('span', 'einheit', einheit));
    l.appendChild(zeile);
    return {l: l, i: i};
  }
  var RAUCHTEILE = {nie: [], ja: ['zig', 'jahre'], frueher: ['zig', 'jahre', 'seit']};
  function rauchFrage(status, f) { return t('f_' + (f === 'jahre' && status === 'frueher' ? 'jahre_frueher' : f)); }
  var FACH = {
    rauchen: {
      leer: function (w) { return !w.status; },
      pruefen: function (b, w) {
        return (RAUCHTEILE[w.status] || []).map(function (f) { return teilFehler(f, w[f], rauchFrage(w.status, f).replace(/\s*[?？؟]$/, '').replace(/^¿/, '')); }).filter(Boolean)[0] || '';
      },
      senden: function (w) {
        var o = {status: w.status};
        (RAUCHTEILE[w.status] || []).forEach(function (f) { var n = teilZahl(f, w[f]); if (n !== undefined) o[f] = n; });
        return o;
      },
      text: function (w) {
        var teile = (RAUCHTEILE[w.status] || []).map(function (f) { var n = teilZahl(f, w[f]); return n === undefined ? '' : t('f_' + f + '_kurz') + ': ' + teilText(n); });
        return [w.status === 'ja' ? t('ja') : t('f_' + w.status)].concat(teile.filter(Boolean)).join(' · ');
      },
      zeigen: function (k) {
        var w = k.wert || {};
        var status = w.status || '';
        var liste = el('div', 'wahl status');
        var kasten = el('div', 'teile');
        var felder = {};
        var zeichnen = function (fokus) {
          var alt = felder;
          felder = {};
          while (kasten.firstChild) kasten.removeChild(kasten.firstChild);
          (RAUCHTEILE[status] || []).forEach(function (f) {
            felder[f] = teilFeld(k, rauchFrage(status, f), '', alt[f] ? alt[f].i.value : w[f]);
            kasten.appendChild(felder[f].l);
          });
          kasten.hidden = !kasten.firstChild;
          if (fokus && kasten.firstChild) vonSelbst(kasten.querySelector('input'));
        };
        ['nie', 'frueher', 'ja'].forEach(function (x) {
          var o = el('button', 'option', x === 'ja' ? t('ja') : t('f_' + x));
          o.type = 'button';
          o.setAttribute('aria-pressed', String(status === x));
          o.addEventListener('click', function () {
            status = x;
            liste.querySelectorAll('button').forEach(function (y) { y.setAttribute('aria-pressed', String(y === o)); });
            zeichnen(true);
            k.knopfWeiter();
            if (x === 'nie') { k.setzen({status: 'nie'}); setTimeout(function () { if (status === 'nie') k.weiterGehen(); }, 220); }
          });
          liste.appendChild(o);
        });
        k.seite.appendChild(liste);
        k.seite.appendChild(kasten);
        zeichnen(false);
        return function () {
          if (!status) return undefined;
          var o = {status: status};
          Object.keys(felder).forEach(function (f) { var v = felder[f].i.value.trim(); if (v !== '') o[f] = v; });
          return o;
        };
      }
    },
    koerper: {
      leer: function (w) { return !['groesse', 'gewicht'].some(function (f) { return String(w[f] === undefined || w[f] === null ? '' : w[f]).trim() !== ''; }); },
      pruefen: function (b, w) {
        var f = teilFehler('groesse', w.groesse, t('f_groesse')) || teilFehler('gewicht', w.gewicht, t('f_gewicht'));
        if (f || !b.pflicht) return f;
        return ['groesse', 'gewicht'].filter(function (x) { return teilZahl(x, w[x]) === undefined; }).map(function (x) { return t('f_' + x) + ': ' + t('zahl'); })[0] || '';
      },
      senden: function (w) {
        var o = {};
        ['groesse', 'gewicht'].forEach(function (f) { var n = teilZahl(f, w[f]); if (n !== undefined) o[f] = n; });
        return o;
      },
      text: function (w) {
        var g = teilZahl('groesse', w.groesse);
        var kg = teilZahl('gewicht', w.gewicht);
        return [g === undefined ? '' : teilText(g) + ' cm', kg === undefined ? '' : teilText(kg) + ' kg'].filter(Boolean).join(', ');
      },
      zeigen: function (k) {
        var w = k.wert || {};
        var kasten = el('div', 'teile zwei');
        var g = teilFeld(k, t('f_groesse'), 'cm', w.groesse);
        var kg = teilFeld(k, t('f_gewicht'), 'kg', w.gewicht);
        // „1,78“ gleich als 178 zeigen, „82,45 kg“ als 82,5: der Patient sieht, was ankommt
        [[g, 'groesse'], [kg, 'gewicht']].forEach(function (x) { x[0].i.addEventListener('change', function () { var n = teilZahl(x[1], x[0].i.value); if (n) x[0].i.value = teilText(n); }); });
        kasten.appendChild(g.l);
        kasten.appendChild(kg.l);
        k.seite.appendChild(kasten);
        if (!k.still) setTimeout(function () { vonSelbst(g.i); }, 0);
        return function () {
          var o = {};
          if (g.i.value.trim() !== '') o.groesse = g.i.value.trim();
          if (kg.i.value.trim() !== '') o.gewicht = kg.i.value.trim();
          return o.groesse || o.gewicht ? o : undefined;
        };
      }
    },
    zeichnung: {
      leer: function (w) { return !w.striche || !w.striche.length; },
      pruefen: function () { return ''; },
      senden: function (w) { return {striche: w.striche}; },
      text: function (w, b, bogen) {
        var namen = (b.farben || []).map(function (f, i) { return w.striche.some(function (s) { return s[0] === i; }) ? farbText(bogen, b, i) : ''; }).filter(Boolean);
        return t('f_z_da') + (namen.length ? ': ' + namen.join(', ') : '');
      },
      zeigen: zeichnungZeigen
    },
    dokumente: {leer: dokLeer, pruefen: dokPruefen, senden: dokSenden, text: dokText, zeigen: dokZeigen}
  };

  // ---- Auf Bild zeichnen ----------------------------------------------------------------------------------------------------
  // Die Vorlage (Linien, Flächen, Beschriftungen oder eigenes Bild) kommt mit dem Bogen; zurück gehen nur Zahlen:
  // striche = [[Farbe, x, y, x, y, …], …] mit x und y von 0 bis 1000. Farben und Grenzen wie Zeichenbild im Modul (Test).
  var ZEICHNEN = {farben: ['#d23b2a', '#1c5fa8', '#e0a100', '#111111'], striche: 150, punkte: 400, gesamt: 3000};
  function farbText(bogen, b, i) {
    var sp = SP !== 'de' && bogen && bogen.sprachen && bogen.sprachen[SP];
    var x = sp && sp.bausteine && sp.bausteine[b.id];
    return (x && x.optionen && x.optionen[i]) || (b.farben || [])[i] || '';
  }
  /** Punkte [[x, y], …] ausdünnen: so wenige, dass der Strich höchstens tol abweicht; notfalls gröber, bis höchstens max Punkte bleiben. */
  function ausduennen(p, max) {
    for (var tol = 2; ; tol *= 1.25) {
      var behalten = {0: true};
      behalten[p.length - 1] = true;
      var offen = [[0, p.length - 1]];
      while (offen.length) {
        var v = offen.pop();
        var a = p[v[0]];
        var dx = p[v[1]][0] - a[0];
        var dy = p[v[1]][1] - a[1];
        var laenge = dx * dx + dy * dy;
        var weit = tol * tol;
        var wo = -1;
        for (var i = v[0] + 1; i < v[1]; i++) {
          var n = laenge ? Math.max(0, Math.min(1, ((p[i][0] - a[0]) * dx + (p[i][1] - a[1]) * dy) / laenge)) : 0;
          var ex = p[i][0] - a[0] - n * dx;
          var ey = p[i][1] - a[1] - n * dy;
          if (ex * ex + ey * ey > weit) { weit = ex * ex + ey * ey; wo = i; }
        }
        if (wo > 0) { behalten[wo] = true; offen.push([v[0], wo], [wo, v[1]]); }
      }
      var o = p.filter(function (x, i) { return behalten[i]; });
      if (o.length <= max) return o;
    }
  }
  function svgEl(name, werte) {
    var e = document.createElementNS('http://www.w3.org/2000/svg', name);
    Object.keys(werte || {}).forEach(function (k) { e.setAttribute(k, werte[k]); });
    return e;
  }
  function zeichnungZeigen(k) {
    var b = k.b;
    var v = b.vorlage || {b: 360, h: 400, f: [], l: [], t: []};
    var striche = ((k.wert || {}).striche || []).slice();
    var vorher = [];         // Stände für „Rückgängig“ (auch nach „Alles löschen“)
    var farbe = 0;
    var kasten = el('div', 'zeichnen');
    var leiste = el('div', 'z-leiste');
    var namen = (b.farben || []).map(function (f, i) { return farbText(k.bogen, b, i); });
    if (namen.length) {
      var wahl = el('div', 'z-farben');
      wahl.setAttribute('role', 'group');
      wahl.setAttribute('aria-label', t('f_z_farbe'));
      namen.forEach(function (name, i) {
        var c = el('button', 'z-farbe z-farbe-' + i);
        c.type = 'button';
        var punkt = el('i');
        punkt.setAttribute('aria-hidden', 'true');
        c.appendChild(punkt);
        c.appendChild(el('span', '', name));
        c.setAttribute('aria-pressed', String(i === 0));
        c.addEventListener('click', function () {
          farbe = i;
          wahl.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === c)); });
        });
        wahl.appendChild(c);
      });
      leiste.appendChild(wahl);
    }
    var svg = svgEl('svg', {viewBox: '0 0 ' + v.b + ' ' + v.h, 'class': 'z-bild', role: 'img', 'aria-label': txt(k.bogen, b, 'frage')});
    var rand = {stroke: '#5c6e69', 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round'};
    var linie = function (d, fuellung) { var p = svgEl('path', rand); p.setAttribute('d', d); p.setAttribute('fill', fuellung); svg.appendChild(p); };
    if (typeof v.bild === 'string' && /^data:image\/jpeg;base64,/.test(v.bild)) svg.appendChild(svgEl('image', {href: v.bild, width: v.b, height: v.h}));
    (v.f || []).forEach(function (d) { linie(d, '#f7f3ee'); });
    (v.l || []).forEach(function (d) { linie(d, 'none'); });
    (v.t || []).forEach(function (x) {
      var s = svgEl('text', {x: x[0], y: x[1], 'text-anchor': 'middle', fill: '#4f635e', 'font-size': 14});
      s.textContent = t('f_z_' + x[2]);
      svg.appendChild(s);
    });
    var ebene = svgEl('g', {fill: 'none', 'stroke-width': 13, 'stroke-opacity': 0.62, 'stroke-linejoin': 'round', 'stroke-linecap': 'round'});
    svg.appendChild(ebene);
    var pfad = function (f, p) {
      var x = p.length > 1 ? p : [p[0], [p[0][0] + 0.3, p[0][1]]];      // ein Tupfer wird ein runder Punkt
      return {stroke: ZEICHNEN.farben[f] || ZEICHNEN.farben[0], d: 'M' + x.map(function (q) { return (q[0] * v.b / 1000).toFixed(1) + ' ' + (q[1] * v.h / 1000).toFixed(1); }).join('L')};
    };
    var paare = function (s) { var o = []; for (var i = 1; i < s.length; i += 2) o.push([s[i], s[i + 1]]); return o; };
    var zurueck = knopf('', 'klein', function () {
      striche = vorher.length ? vorher.pop() : striche.slice(0, -1);
      zeichnen();
      if (striche.length) k.knopfWeiter();
    });
    zurueck.appendChild(el('span', '', '↶ ' + t('f_z_zurueck')));
    var weg = knopf(t('f_z_weg'), 'klein', function () { vorher.push(striche); striche = []; zeichnen(); });
    var werkzeug = el('div', 'z-werkzeug');
    werkzeug.appendChild(zurueck);
    werkzeug.appendChild(weg);
    leiste.appendChild(werkzeug);
    var voll = el('p', 'hinweis z-voll', t('f_z_voll'));
    voll.setAttribute('role', 'status');
    voll.hidden = true;
    leiste.appendChild(voll);
    var zeichnen = function () {
      while (ebene.firstChild) ebene.removeChild(ebene.firstChild);
      striche.forEach(function (s) { ebene.appendChild(svgEl('path', pfad(s[0], paare(s)))); });
      zurueck.disabled = !striche.length && !vorher.length;
      weg.disabled = !striche.length;
      voll.hidden = true;
    };
    var platz = function () {
      var n = 0;
      striche.forEach(function (s) { n += (s.length - 1) / 2; });
      return striche.length < ZEICHNEN.striche ? Math.min(ZEICHNEN.punkte, ZEICHNEN.gesamt - n) : 0;       // Punkte, die der nächste Strich haben darf
    };
    // Zeichnen mit Finger, Stift oder Maus: immer nur ein Strich gleichzeitig; der Stift geht vor (aufliegender Handballen zählt nicht).
    var jetzt = null;        // {id, art, punkte, pfad}
    var ort = function (e) {
      var m = svg.getScreenCTM();
      if (!m) return null;
      var q = svg.createSVGPoint();
      q.x = e.clientX;
      q.y = e.clientY;
      q = q.matrixTransform(m.inverse());
      var g = function (z, von) { return Math.max(0, Math.min(1000, Math.round(z * 1000 / von))); };
      return [g(q.x, v.b), g(q.y, v.h)];
    };
    var verwerfen = function () { if (jetzt) { jetzt.pfad.remove(); jetzt = null; } };
    svg.addEventListener('pointerdown', function (e) {
      if (e.button > 0) return;
      e.preventDefault();
      if (jetzt) { if (e.pointerType !== 'pen' || jetzt.art === 'pen') return; verwerfen(); }
      if (platz() < 20) { voll.hidden = false; return; }
      var p = ort(e);
      if (!p) return;
      try { svg.setPointerCapture(e.pointerId); } catch (x) { /* ohne Festhalten geht es auch */ }
      jetzt = {id: e.pointerId, art: e.pointerType, punkte: [p], pfad: svgEl('path', pfad(farbe, [p]))};
      ebene.appendChild(jetzt.pfad);
    });
    svg.addEventListener('pointermove', function (e) {
      if (!jetzt || e.pointerId !== jetzt.id) return;
      e.preventDefault();
      var teile = e.getCoalescedEvents ? e.getCoalescedEvents() : [];
      (teile.length ? teile : [e]).forEach(function (x) {
        var p = ort(x);
        var l = jetzt.punkte[jetzt.punkte.length - 1];
        if (p && Math.abs(p[0] - l[0]) + Math.abs(p[1] - l[1]) >= 3 && jetzt.punkte.length < 5000) jetzt.punkte.push(p);
      });
      jetzt.pfad.setAttribute('d', pfad(farbe, jetzt.punkte).d);
    });
    svg.addEventListener('pointerup', function (e) {
      if (!jetzt || e.pointerId !== jetzt.id) return;
      vorher.push(striche);
      striche = striche.concat([[farbe].concat([].concat.apply([], ausduennen(jetzt.punkte, platz())))]);
      jetzt = null;
      zeichnen();
      k.knopfWeiter();       // Meldung „Bitte beantworten …“ ist erledigt
    });
    svg.addEventListener('pointercancel', function (e) { if (jetzt && e.pointerId === jetzt.id) verwerfen(); });
    // Die Seite darf beim Zeichnen nicht rollen (touch-action im Stil; ältere Safari brauchen das hier).
    svg.addEventListener('touchmove', function (e) { e.preventDefault(); }, {passive: false});
    if (!b.hilfe) k.seite.appendChild(el('p', 'hinweis', t('f_z_malen') + (b.pflicht ? '' : ' ' + t('f_z_ohne', {w: t('weiter')}))));
    kasten.appendChild(leiste);
    kasten.appendChild(svg);
    k.seite.appendChild(kasten);
    zeichnen();
    return function () { return striche.length ? {striche: striche} : undefined; };
  }

  // ---- Dokumente hochladen ----------------------------------------------------------------------------------------------------
  // Antwort w = {k: Schlüssel, arbeit: laufende Vorbereitungen, dok: [{n: Nummer der Bezeichnung, -1 = anderes Dokument, undefined = noch offen, pdf: ja/nein,
  // seiten: [{d: Kennung, a: 'jpg'|'heic'|'pdf', blob, url, r: Vierteldrehungen, da: schon übertragene Teile}]}]}. Die Dateien bleiben bis zum Absenden auf dem Gerät; Fotos werden
  // dort verkleinert und neu gespeichert (ohne Aufnahmeort), PDF bleiben, wie sie sind. Zur mehrseitigen PDF setzt sie der Praxisserver zusammen (Anlagen.php).
  // Grenzen wie Briefkasten::DATEIEN_… und Anlagen im Modul (Test).
  var DOK = {dok: 10, seiten: 20, dateien: 60, mb: 10, gesamt: 40, kante: 2400, teil: 786432, stufe: 65536, sonst: -1};
  function dokNamen(b) { return b.namen || []; }
  function dokName(b, n, bogen) {
    if (n === DOK.sonst) return t('f_d_sonst');
    var sp = SP !== 'de' && bogen && bogen.sprachen && bogen.sprachen[SP], x = sp && sp.bausteine && sp.bausteine[b.id];
    return (x && x.optionen && x.optionen[n]) || dokNamen(b)[n] || '';
  }
  /** „3 Seiten“ oder „PDF“. */
  function dokUmfang(d) { return d.pdf ? 'PDF' : (d.seiten.length === 1 ? t('f_d_s', {n: 1}).replace(/^(.*)\s1$/, '1 $1') : t('f_d_seiten', {n: d.seiten.length})); }
  function dokLeer(w) { return !w.arbeit && (!w.dok || !w.dok.length); }
  function dokPruefen(b, w) {
    if (w.arbeit) return t('f_d_arbeit');
    return w.dok.some(function (d) { return d.n === undefined; }) ? t('f_d_was_fehlt') : '';
  }
  /** Länge mit Auffüllung: Der Briefkasten sieht die Größe einer Datei nur auf 64 KB genau. */
  function dokLaenge(bytes) { return Math.max(1, Math.ceil(bytes / DOK.stufe)) * DOK.stufe; }
  function dokTeile(bytes) { return Math.ceil(dokLaenge(bytes) / DOK.teil); }
  function dokSenden(w) {
    return {k: w.k, dok: w.dok.map(function (d) { return {n: d.n, seiten: d.seiten.map(function (s) { return {d: s.d, a: s.a, g: s.blob.size, t: dokTeile(s.blob.size), r: s.r}; })}; })};
  }
  function dokText(w, b, bogen) { return w.dok.map(function (d) { return dokName(b, d.n, bogen) + ' (' + dokUmfang(d) + ')'; }).join(', '); }
  function dokKennung() { return b64(krypto.getRandomValues(new Uint8Array(16))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }

  /** Art nach den ersten Bytes, nie nach Namen oder Angabe des Browsers: 'pdf' | 'heic' | 'bild' (der Browser versucht es). */
  function dokArt(kopf) {
    var text = Array.prototype.map.call(kopf, function (c) { return String.fromCharCode(c); }).join('');
    if (text.indexOf('%PDF-') >= 0) return 'pdf';
    return text.slice(4, 8) === 'ftyp' && /^(heic|heix|heim|heis|hevc|hevx|mif1|msf1)$/.test(text.slice(8, 12)) ? 'heic' : 'bild';
  }
  function dokBytes(blob) {
    return blob.arrayBuffer ? blob.arrayBuffer() : new Promise(function (gut, schlecht) { var l = new FileReader(); l.onload = function () { gut(l.result); }; l.onerror = schlecht; l.readAsArrayBuffer(blob); });
  }
  /** Foto verkleinern und als JPEG neu speichern (der Browser richtet es dabei nach der Aufnahme aus); wirft, wenn er es nicht lesen kann. */
  function dokVerkleinern(datei) {
    return new Promise(function (gut, schlecht) {
      var url = URL.createObjectURL(datei), bild = new Image();
      bild.onerror = function () { URL.revokeObjectURL(url); schlecht(new Error('bild')); };
      bild.onload = function () {
        var b = bild.naturalWidth, h = bild.naturalHeight, f = Math.min(1, DOK.kante / Math.max(b, h)), c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(b * f));
        c.height = Math.max(1, Math.round(h * f));
        var x = c.getContext('2d');
        if (!b || !h || !x) { URL.revokeObjectURL(url); schlecht(new Error('bild')); return; }
        x.fillStyle = '#fff';
        x.fillRect(0, 0, c.width, c.height);
        x.imageSmoothingQuality = 'high';
        x.drawImage(bild, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob(function (neu) { c.width = c.height = 0; if (neu && neu.size > 100) gut(neu); else schlecht(new Error('bild')); }, 'image/jpeg', 0.82);
      };
      bild.src = url;
    });
  }
  /** Eine gewählte Datei vorbereiten: {a, blob}; wirft einen Fehler mit dem Text für den Patienten. */
  async function dokVorbereiten(datei) {
    var kopf = new Uint8Array(await dokBytes(datei.slice(0, 1024))), art = dokArt(kopf);
    if (art === 'pdf') {
      if (datei.size > DOK.mb * 1048576) throw new Error(t('f_d_gross', {n: DOK.mb}));
      if (new TextDecoder('latin1').decode(await dokBytes(datei)).indexOf('/Encrypt') >= 0) throw new Error(t('f_d_kennwort'));
      return {a: 'pdf', blob: datei};
    }
    try { return {a: 'jpg', blob: await dokVerkleinern(datei)}; } catch (e) { /* unten */ }
    if (art !== 'heic') throw new Error(t('f_d_unlesbar'));
    if (datei.size > DOK.mb * 1048576) throw new Error(t('f_d_gross', {n: DOK.mb}));
    return {a: 'heic', blob: datei};      // dieser Browser kann HEIC nicht anzeigen: unverändert mitschicken, der Praxisserver wandelt es um
  }

  function dokZeigen(k) {
    var b = k.b, namen = dokNamen(b), w = k.wert && k.wert.dok ? k.wert : {k: b64(krypto.getRandomValues(new Uint8Array(32))), arbeit: 0, dok: []};
    var tablet = !VORSCHAU && tabletLesen() !== null, handy = tablet;
    try { handy = handy || window.matchMedia('(pointer: coarse)').matches; } catch (e) { /* ohne Kameraknopf */ }
    var kasten = el('div', 'd-liste'), melden = el('p', 'fehler'), gross = '', dazu = false;
    melden.hidden = true;
    melden.setAttribute('role', 'alert');
    /** Dateien übernehmen: Fotos werden Seiten von ziel (oder eines neuen Dokuments), jede PDF ein eigenes. */
    var nehmen = async function (dateien, ziel) {
      melden.hidden = true;
      dazu = false;
      w.arbeit++;
      k.setzen(w);
      zeichnen();
      for (var i = 0; i < dateien.length; i++) {
        try {
          var x = await dokVorbereiten(dateien[i]);
          var alle = w.dok.reduce(function (s, d) { return s.concat(d.seiten); }, []);
          var bytes = alle.reduce(function (s, y) { return s + dokLaenge(y.blob.size); }, dokLaenge(x.blob.size));
          var neu = x.a === 'pdf' || !ziel || w.dok.indexOf(ziel) < 0;
          if (alle.length >= DOK.dateien || bytes > DOK.gesamt * 1048576 || (neu ? w.dok.length >= DOK.dok : ziel.seiten.length >= DOK.seiten)) throw new Error(t('f_d_viel'));
          var seite = {d: dokKennung(), a: x.a, blob: x.blob, url: x.a === 'jpg' ? URL.createObjectURL(x.blob) : '', r: 0, da: 0};
          if (neu) {
            var d = {n: namen.length === 1 ? 0 : undefined, pdf: x.a === 'pdf', seiten: [seite]};
            w.dok.push(d);
            if (!d.pdf) ziel = d;
          } else ziel.seiten.push(seite);
        } catch (e) { melden.textContent = e && e.message && e.message !== 'bild' ? e.message : t('f_d_unlesbar'); melden.hidden = false; }
      }
      w.arbeit--;
      k.setzen(w);
      k.knopfWeiter();
      zeichnen();
    };
    /** Knopf mit verstecktem Dateifeld; kamera: öffnet am Handy gleich die Kamera. */
    var waehlen = function (text, klasse, kamera, ziel) {
      var feld = el('input', 'd-datei');
      feld.type = 'file';
      feld.tabIndex = -1;
      feld.setAttribute('aria-hidden', 'true');
      feld.accept = kamera ? 'image/*' : 'image/*,.heic,.heif,application/pdf';
      if (kamera) feld.setAttribute('capture', 'environment'); else feld.multiple = true;
      var o = el('span', 'd-wahl');
      var kn = knopf(text, klasse + (kamera ? ' d-kamera' : ''), function () { feld.click(); });
      feld.addEventListener('change', function () { var l = Array.prototype.slice.call(feld.files || []); feld.value = ''; if (l.length) nehmen(l, ziel); });
      o.appendChild(kn);
      o.appendChild(feld);
      return o;
    };
    /** Kamera und Auswahl; am Tablet der Praxis nur die Kamera (die Bilder darauf gehören niemandem hier). */
    var knoepfe = function (ziel, klasse) {
      var o = el('div', 'd-knoepfe');
      if (handy) o.appendChild(waehlen(ziel ? t('f_d_seite') : t('f_d_foto'), klasse, true, ziel));
      if (!tablet) o.appendChild(waehlen(t('f_d_datei'), klasse, false, ziel));
      return o;
    };
    var kachel = function (d, s, i) {
      var li = el('li', 'd-seite' + (gross === s.d ? ' gross' : ''));
      var bild = s.url ? el('button', 'd-bild') : el('span', 'd-bild');
      if (s.url) {
        bild.type = 'button';
        var im = el('img', 'd-r' + s.r);
        im.alt = '';
        im.src = s.url;
        bild.appendChild(im);
        bild.setAttribute('aria-label', t('f_d_s', {n: i + 1}));
        bild.setAttribute('aria-expanded', String(gross === s.d));
        bild.addEventListener('click', function () { gross = gross === s.d ? '' : s.d; zeichnen(); });
      } else bild.appendChild(el('b', '', s.a === 'pdf' ? 'PDF' : 'HEIC'));
      li.appendChild(bild);
      if (s.a === 'heic') li.appendChild(el('small', '', t('f_d_ohne_bild')));
      var zeile = el('div', 'd-werkzeug');
      var eins = function (zeichen, name, tun, aus) {
        var kn = knopf(zeichen, '', tun);
        kn.setAttribute('aria-label', name + (d.pdf ? '' : ' – ' + t('f_d_s', {n: i + 1})));
        kn.title = name;
        kn.disabled = !!aus;
        zeile.appendChild(kn);
      };
      var tauschen = function (j) { return function () { var x = d.seiten[i]; d.seiten[i] = d.seiten[j]; d.seiten[j] = x; k.setzen(w); zeichnen(); }; };
      if (d.seiten.length > 1) { var rtl = SP === 'ar'; eins(rtl ? '→' : '←', t('f_d_frueher'), tauschen(i - 1), i === 0); eins(rtl ? '←' : '→', t('f_d_spaeter'), tauschen(i + 1), i === d.seiten.length - 1); }
      if (s.url) eins('↻', t('f_d_drehen'), function () { s.r = (s.r + 1) % 4; k.setzen(w); zeichnen(); });
      eins('✕', t('f_d_weg'), function () {
        if (s.url) URL.revokeObjectURL(s.url);
        d.seiten.splice(i, 1);
        if (!d.seiten.length) w.dok.splice(w.dok.indexOf(d), 1);
        k.setzen(w);
        zeichnen();
      });
      if (!d.pdf) li.appendChild(el('span', 'd-nr', String(i + 1)));
      li.appendChild(zeile);
      return li;
    };
    var zeichnen = function () {
      while (kasten.firstChild) kasten.removeChild(kasten.firstChild);
      w.dok.forEach(function (d, nr) {
        var g = el('section', 'd-dok');
        g.appendChild(el('h3', '', namen.length === 1 ? dokName(b, 0, k.bogen) + (w.dok.length > 1 ? ' ' + (nr + 1) : '') : (d.n === undefined ? t('f_d_dok', {n: nr + 1}) : dokName(b, d.n, k.bogen))));
        if (namen.length > 1) {
          if (d.n === undefined) g.appendChild(el('p', 'd-was', t('f_d_was')));
          var wahl = el('div', 'd-namen');
          namen.map(function (x, i) { return i; }).concat([DOK.sonst]).forEach(function (n) {
            var o = knopf(dokName(b, n, k.bogen), 'd-name', function () { d.n = n; k.setzen(w); melden.hidden = true; zeichnen(); });
            o.setAttribute('aria-pressed', String(d.n === n));
            wahl.appendChild(o);
          });
          g.appendChild(wahl);
        }
        var l = el('ol', 'd-seiten');
        d.seiten.forEach(function (s, i) { l.appendChild(kachel(d, s, i)); });
        g.appendChild(l);
        if (!d.pdf && d.seiten.length < DOK.seiten && !w.arbeit) g.appendChild(knoepfe(d, 'd-klein'));
        kasten.appendChild(g);
      });
      if (w.arbeit) { var p = el('p', 'status', t('f_d_arbeit')); p.setAttribute('role', 'status'); kasten.appendChild(p); }
      else if (!w.dok.length) kasten.appendChild(knoepfe(null, 'd-gross'));
      else if (w.dok.length < DOK.dok) kasten.appendChild(dazu ? knoepfe(null, 'd-gross') : knopf('+ ' + t('f_d_mehr'), 'd-gross d-dazu', function () { dazu = true; zeichnen(); }));
    };
    if (!b.hilfe) k.seite.appendChild(el('p', 'hinweis', t('f_d_tipp')));
    k.seite.appendChild(kasten);
    k.seite.appendChild(melden);
    zeichnen();
    return function () { return dokLeer(w) ? undefined : w; };
  }

  /** Einen Teil verschlüsseln: IV (12) + Geheimtext mit Prüfsumme; gebunden an Einladung, Datei und Platz. klar = ganze Datei, gleich auf volle 64 KB aufgefüllt. */
  async function dokVerschluesseln(klar, schluessel, id, datei, i) {
    var n = dokTeile(klar.length), ende = Math.min((i + 1) * DOK.teil, dokLaenge(klar.length)), teil = new Uint8Array(ende - i * DOK.teil);
    teil.set(klar.subarray(i * DOK.teil, Math.min(ende, klar.length)));
    var aes = await krypto.subtle.importKey('raw', vonB64(schluessel), {name: 'AES-GCM'}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    return aneinander(iv, new Uint8Array(await krypto.subtle.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode('praxisherz-dokument-v1|' + id + '|' + datei + '|' + i + '|' + n)}, aes, teil)));
  }
  /**
   * Alle Dokumente der Antworten übertragen, Teil für Teil, je Teil bis zu drei Versuche. Was schon drüben ist (s.da), geht nach einer Unterbrechung nicht noch einmal hinaus.
   * werte = Antworten der Bausteine dieser Art; fortschritt(Prozent).
   */
  async function dokHochladen(werte, adresse, id, ticket, fortschritt) {
    var liste = [], summe = 0, fertig = 0;
    werte.forEach(function (w) { w.dok.forEach(function (d) { d.seiten.forEach(function (s) { liste.push([s, w.k]); summe += dokTeile(s.blob.size); }); }); });
    for (var x = 0; x < liste.length; x++) {
      var s = liste[x][0], n = dokTeile(s.blob.size), klar = null;
      for (var i = 0; i < n; i++) {
        if (i >= s.da) {
          if (!klar) klar = new Uint8Array(await dokBytes(s.blob));
          var teil = await dokVerschluesseln(klar, liste[x][1], id, s.d, i), gut = false;
          for (var v = 0; v < 3 && !gut; v++) {
            if (v) await new Promise(function (weiter) { setTimeout(weiter, 1500 * v); });
            var r = null;
            try {
              r = await fetch(adresse + '/datei', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/octet-stream', 'X-Ticket': ticket, 'X-Datei': s.d, 'X-Teil': i + '/' + n}, body: teil});
            } catch (e) { continue; }      // Netz weg: noch einmal
            var j = await r.json().catch(function () { return {}; });
            gut = r.ok && j.ok === true;
            if (!gut && r.status < 500) throw new Error(j.grund === 'viel' ? t('f_d_viel') : (r.status === 400 || r.status === 404 || r.status === 410) && j.fehler ? j.fehler : t('f_d_fehler', {w: t('absenden')}));
          }
          if (!gut) throw new Error(t('f_d_fehler', {w: t('absenden')}));
          s.da = i + 1;
        }
        fertig++;
        fortschritt(Math.round(fertig / summe * 100));
      }
    }
  }

  // ---- Logik des Fragebogens (auch unter Node testbar) -------------------------------------------------------------------

  /** Ist der Baustein sichtbar? „wenn“: nur zeigen, wenn die Antwort auf einen früheren Baustein passt; „und“ = zweite Bedingung (Versicherung). */
  function sichtbar(b, antworten) { return bedingung(b.wenn, antworten) && bedingung(b.und, antworten); }

  function bedingung(wenn, antworten) {
    if (!wenn || !wenn.id) return true;
    var w = antworten[wenn.id];
    if (wenn.op) {   // freie Eingaben (Text, Zahl, Datum …): „ausgefüllt“ oder „leer“
      var voll = w !== undefined && w !== null && !Array.isArray(w) && (w.striche ? w.striche.length > 0 : String(w).trim() !== '');
      return wenn.op === 'leer' ? !voll : voll;
    }
    if (w === undefined || w === null) return false;
    if (FACH_STATUS(w)) return w.status === wenn.wert;
    if (typeof w === 'string' && typeof wenn.wert === 'number') return false;   // eigener Text bei „Sonstiges“ ist keine Antwortnummer
    if (Array.isArray(w)) return w.indexOf(wenn.wert) >= 0;
    return String(w) === String(wenn.wert);
  }

  /** offen (freiwillig): siehe „Schon Festgelegtes“; Text und Unterschrift zu einer nur bestätigten Frage (Feld „zu“) entfallen. */
  function folge(bogen, antworten, offen) {
    // Antworten auf inzwischen ausgeblendete Fragen zählen nicht (nach „Zurück“ anders geantwortet); der Praxisserver rechnet ebenso.
    var o = [], gilt = {};
    (bogen.bausteine || []).forEach(function (b) { if (sichtbar(b, gilt) && !(b.zu && entfaellt(bogen, antworten, offen || {}, b.zu))) { o.push(b); if (antworten[b.id] !== undefined) gilt[b.id] = antworten[b.id]; } });
    return o;
  }

  function leer(b, w) {
    if (w === undefined || w === null || w === '') return true;
    if (Array.isArray(w)) return w.length === 0;
    if (FACH[b.typ]) return FACH[b.typ].leer(w);
    return false;
  }

  /** Löst diese Antwort den Stopp-Hinweis aus? '112' | 'heute' | '' */
  function stoppArt(b, w) {
    if (!b || !b.stopp || !Array.isArray(b.stopp.bei) || (b.stopp.art !== '112' && b.stopp.art !== 'heute')) return '';
    return (Array.isArray(w) ? w : [w]).some(function (x) { return b.stopp.bei.indexOf(x) >= 0; }) ? b.stopp.art : '';
  }
  /** Der dringendste Hinweis zu allen Antworten (Übersicht und letzte Seite). */
  function stoppGesamt(bogen, antworten, offen) {
    var a = folge(bogen, antworten, offen).map(function (b) { return stoppArt(b, antworten[b.id]); });
    return a.indexOf('112') >= 0 ? '112' : (a.indexOf('heute') >= 0 ? 'heute' : '');
  }
  /** Vorbelegte Antwort der Praxis, bei Mehrfachauswahl als Liste; undefined = keine. */
  function vorgabe(b) {
    if ((b.typ !== 'auswahl' && b.typ !== 'mehrfach') || typeof b.vorwahl !== 'number' || !(b.optionen || [])[b.vorwahl]) return undefined;
    return b.typ === 'mehrfach' ? [b.vorwahl] : b.vorwahl;
  }
  /** Mehrfachauswahl nach einem Tipp auf x: „Nichts davon“ (allein) wählt die anderen ab, jede andere Antwort wählt „Nichts davon“ ab. Bliebe nichts übrig, gilt wieder die Vorbelegung. */
  function mehrfachTipp(b, gewaehlt, x) {
    var allein = function (i) { return !!((b.optionen || [])[i] || {}).allein; };
    if (gewaehlt.indexOf(x) >= 0) {
      var rest = gewaehlt.filter(function (i) { return i !== x; }), vor = vorgabe(b);
      return rest.length || vor === undefined ? rest : vor;
    }
    return (allein(x) ? [] : gewaehlt.filter(function (i) { return !allein(i); })).concat([x]);
  }

  /** Fehlertext oder '' für die Antwort auf einen Baustein. */
  function pruefen(b, w) {
    if (b.typ === 'info') return '';
    if (leer(b, w)) return b.pflicht ? t('pflicht') : '';
    if (FACH[b.typ]) return FACH[b.typ].pruefen(b, w);
    if (b.typ === 'zahl') {
      var z = String(w).replace(',', '.');
      if (!/^-?\d{1,7}(\.\d{1,3})?$/.test(z)) return t('zahl');
      var n = parseFloat(z);
      if (typeof b.min === 'number' && n < b.min) return t('klein', {n: b.min});
      if (typeof b.max === 'number' && n > b.max) return t('gross', {n: b.max});
    }
    if (b.typ === 'datum' && !/^\d{4}-\d{2}-\d{2}$/.test(String(w))) return t('datum');
    if ((b.typ === 'text' && String(w).length > 300) || (b.typ === 'textlang' && String(w).length > 3000)) return t('lang');
    var eigen = b.typ === 'auswahl' ? [w] : (b.typ === 'mehrfach' && Array.isArray(w) ? w : []);
    if (eigen.some(function (x) { return typeof x === 'string' && x.length > 300; })) return t('lang');
    if (b.typ === 'telefon' && (!/^\+?[0-9 ()\/.-]{6,30}$/.test(String(w)) || String(w).replace(/\D/g, '').length < 6)) return t('telefon');
    if (b.typ === 'email' && !/^[^\s@]{1,64}@[^\s@]{1,253}\.[A-Za-z]{2,63}$/.test(String(w))) return t('email');
    return '';
  }

  /** Erste sichtbare Frage ohne gültige Antwort (Pflicht, Grenzen): {pos, text}, sonst null. Letzte Prüfung vor dem Absenden. */
  function ersterFehler(bogen, antworten, offen) {
    var o = null;
    folge(bogen, antworten, offen).some(function (b, i) { var x = pruefen(b, antworten[b.id]); if (x) o = {pos: i, text: x}; return !!x; });
    return o;
  }

  /** Nur die Antworten sichtbarer Bausteine (versteckte werden nicht mitgeschickt). */
  function auswahl(bogen, antworten, offen) {
    var o = {};
    folge(bogen, antworten, offen).forEach(function (b) { if (b.typ !== 'info' && !leer(b, antworten[b.id])) o[b.id] = FACH[b.typ] ? FACH[b.typ].senden(antworten[b.id]) : antworten[b.id]; });
    return o;
  }

  // ---- Schon Festgelegtes: nur bestätigen -----------------------------------------------------------------------------------
  // Baustein „auswahl“ mit bekannt = Nummer der Antwort bzw. „janein“ mit bekannt = 'ja', die beim Patienten schon gilt (setzt der Praxisserver), thema = email|sms|erinnerung|rechnung|abrechnung
  // (mehrere mit Leerzeichen). Bausteine mit zu = Kennung einer solchen Frage (ihr Einwilligungstext, ihre Unterschrift) kommen erst nach „Ändern“.
  // offen[id] = true: Der Patient hat die Frage selbst beantwortet („Ändern“); sonst gilt der gezeigte Stand als bestätigt.

  /** Gibt es zu diesem Baustein einen bekannten Stand, den die Seite zeigen kann? */
  function istBekannt(b) { return b.typ === 'janein' ? b.bekannt === 'ja' : b.typ === 'auswahl' && typeof b.bekannt === 'number' && !!(b.optionen || [])[b.bekannt]; }
  /** Geht es in beiden Fragen (auch) um dieselbe Sache? */
  function gleichesThema(a, b) { return (a.thema || '').split(' ').some(function (x) { return x && (b.thema || '').split(' ').indexOf(x) >= 0; }); }
  /** Zeigt die Frage mit dieser Kennung nur den bekannten Stand? Dann ist ihr Text schon gelesen und unterschrieben. */
  function entfaellt(bogen, antworten, offen, id) {
    var liste = bogen.bausteine || [], b = liste.filter(function (x) { return x.id === id; })[0];
    return !!b && istBekannt(b) && !offen[id] && (leer(b, antworten[id]) || antworten[id] === b.bekannt)
      && !liste.some(function (x) { return x.id !== id && gleichesThema(x, b) && istBekannt(x) && offen[x.id] && antworten[x.id] !== x.bekannt; });
  }
  /** Dieselbe Sache in einer anderen Frage (auch eines anderen Bogens, Sammelbogen) schon bewusst anders beantwortet? Dann fragt auch dieser Baustein ganz normal. */
  function widersprochen(bogen, antworten, offen, b) {
    return folge(bogen, antworten, offen).some(function (x) { return x.id !== b.id && gleichesThema(x, b) && istBekannt(x) && offen[x.id] && antworten[x.id] !== x.bekannt; });
  }
  /** Steht dieser Baustein als Zeile mit „Ändern“ da (statt als Frage)? */
  function alsZeile(bogen, antworten, offen, b) {
    return istBekannt(b) && (offen[b.id] ? !leer(b, antworten[b.id]) : !widersprochen(bogen, antworten, offen, b));
  }
  /** Nur bestätigte Bausteine (gezeigt, nicht geändert): ihre Kennungen gehen mit den Antworten an die Praxis. */
  function bestaetigte(bogen, antworten, offen) {
    return folge(bogen, antworten, offen).filter(function (b) { return istBekannt(b) && !offen[b.id] && antworten[b.id] === b.bekannt; }).map(function (b) { return b.id; });
  }

  // ---- Ein Abschnitt je Seite (Wahl des Nutzers 23.12.2026: Entwurf B) ------------------------------------------------------

  /** Passt die Frage mit anderen auf eine Seite? Unterschrift, Zeichnung, Dokumente, lange Texte und schon Festgelegtes stehen weiter allein. */
  function seitenfaehig(b) {
    if (!b.ab || b.seite === 'kontakt' || b.bekannt !== undefined || b.zu) return false;
    if (b.typ === 'info') return String(b.text || '').length <= 400;
    return ['unterschrift', 'zeichnung', 'dokumente'].indexOf(b.typ) < 0;
  }
  /**
   * Seite, zu der die Stelle pos gehört: {liste, von, bis}; null = Frage für sich. liste = alle Bausteine der Seite, auch gerade ausgeblendete Nachfragen;
   * von, bis = Stellen der ersten und letzten sichtbaren.
   */
  function abschnittTeil(bogen, antworten, offen, pos) {
    var f = folge(bogen, antworten, offen), alle = bogen.bausteine || [], b = f[pos];
    if (!b || !seitenfaehig(b)) return null;
    var von = alle.indexOf(b), bis = von, dazu = function (x) { return !!x && x.ab === b.ab && seitenfaehig(x); };
    while (dazu(alle[von - 1])) von--;
    while (dazu(alle[bis + 1])) bis++;
    var liste = alle.slice(von, bis + 1), da = liste.filter(function (x) { return f.indexOf(x) >= 0; });
    if (liste.filter(function (x) { return x.typ !== 'info'; }).length < 2) return null;
    return {liste: liste, von: f.indexOf(da[0]), bis: f.indexOf(da[da.length - 1])};
  }
  /** Zusammengehörendes: jede Frage mit ihren Nachfragen. */
  function gruppieren(liste) {
    var o = [], zu = {};
    liste.forEach(function (b) {
      var g = b.wenn && zu[b.wenn.id];
      if (!g) { g = []; o.push(g); }
      g.push(b); zu[b.id] = g;
    });
    return o;
  }
  /** Der wievielte Abschnitt ist die Stelle pos? {n, m}; null ohne Abschnitte (dann zählen die Fragen). */
  function schritte(bogen, antworten, offen, pos) {
    var f = folge(bogen, antworten, offen), letzter = null, m = 0, n = 0;
    if (f[pos] && !f[pos].ab && f[pos].seite !== 'kontakt') return null;
    f.forEach(function (b, i) {
      var name = b.seite === 'kontakt' ? '\n' : b.ab;
      if (name && name !== letzter) { m++; letzter = name; }
      if (i === pos) n = m;
    });
    return m > 1 && n > 0 ? {n: n, m: m} : null;
  }

  // ---- Kontakt und Einwilligungen auf einer Seite ---------------------------------------------------------------------------

  /** Sichtbare Bausteine der Seite, zu der die Stelle pos gehört: {von, liste}; null = eine gewöhnliche Frage. */
  function kontaktTeil(bogen, antworten, offen, pos) {
    var f = folge(bogen, antworten, offen), von = pos, bis = pos;
    if (!f[pos] || f[pos].seite !== 'kontakt') return null;
    while (von > 0 && f[von - 1].seite === 'kontakt') von--;
    while (f[bis + 1] && f[bis + 1].seite === 'kontakt') bis++;
    return {von: von, liste: f.slice(von, bis + 1)};
  }
  /** „Ja, mit allem einverstanden“: Antworten für alles, was noch offen ist – nie über eine eigene Antwort. */
  function einverstanden(liste, antworten) {
    var o = {};
    liste.forEach(function (b) { if (b.typ === 'auswahl' && typeof b.ja === 'number' && leer(b, antworten[b.id])) o[b.id] = b.ja; });
    return o;
  }
  /** Erster Fehler der Seite: {id, text}, sonst null. Wer etwas per E-Mail oder SMS möchte, gibt dafür Adresse oder Nummer an. */
  function kontaktFehler(liste, antworten) {
    var o = null;
    liste.some(function (b) { var x = pruefen(b, antworten[b.id]); if (x) o = {id: b.id, text: x}; return !!x; });
    if (o) return o;
    [['email', 'mail', 'k_mail'], ['telefon', 'tel', 'k_tel']].some(function (a) {
      var feld = liste.filter(function (b) { return b.typ === a[0]; })[0];
      if (!feld || !leer(feld, antworten[feld.id]) || !liste.some(function (b) { return (b[a[1]] || []).indexOf(antworten[b.id]) >= 0; })) return false;
      o = {id: feld.id, text: t(a[2])};
      return true;
    });
    return o;
  }

  function antwortText(b, w, bogen) {
    if (leer(b, w)) return '–';
    if (FACH[b.typ]) return FACH[b.typ].text(w, b, bogen);
    if (b.typ === 'janein') return w === 'ja' ? t('ja') : t('nein');
    var eine = function (i) { return typeof i === 'string' ? t('sonstiges') + ': ' + i : optText(bogen, b, i); };
    if (b.typ === 'auswahl') return eine(w) || '–';
    if (b.typ === 'mehrfach') return w.map(eine).join(', ');
    if (b.typ === 'datum') { var d = String(w).split('-'); return d[2] + '.' + d[1] + '.' + d[0]; }
    if (b.typ === 'unterschrift') return t('unterschrieben');
    return String(w);
  }

  /**
   * Fester Link: Der Bogen enthält alle Fragen; nach den Angaben zur Person fallen die für andere Geschlechter und Altersstufen weg, samt allem, was
   * davon abhängt (Boegen::fuerPatient im Praxisserver rechnet gleich). Geschlecht '' = nicht angegeben: nichts fällt deswegen weg.
   */
  function fuerPatient(bogen, geschlecht, alter) {
    var weg = {}, o = {};
    Object.keys(bogen).forEach(function (k) { o[k] = bogen[k]; });
    o.bausteine = (bogen.bausteine || []).filter(function (b) {
      var nur = b.nur || {};
      var passt = !((geschlecht && nur.geschlecht && nur.geschlecht.indexOf(geschlecht) < 0) || (alter !== null && typeof nur.alter_min === 'number' && alter < nur.alter_min)
        || (alter !== null && typeof nur.alter_max === 'number' && alter > nur.alter_max) || (b.wenn && weg[b.wenn.id]));
      if (!passt) weg[b.id] = true;
      return passt;
    });
    return o;
  }
  function alterAm(geb, heute) {
    var g = geb.split('-').map(Number);
    return heute.getFullYear() - g[0] - (heute.getMonth() + 1 < g[1] || (heute.getMonth() + 1 === g[1] && heute.getDate() < g[2]) ? 1 : 0);
  }

  // ---- Zwischenspeichern auf dem Handy ----------------------------------------------------------------------------------------

  var MERK = 'ph-fb-';
  var MERK_TAGE = 14;
  /** Fester Link: Sein Anhang ist für alle gleich, das Gemerkte schützt dort nur das Geburtsdatum – deshalb höchstens einen Tag. */
  var MERK_TAGE_FEST = 1;
  /** So viele falsche Geburtsdaten beim Weitermachen, dann ist das Gemerkte gelöscht. */
  var MERK_VERSUCHE = 5;
  var GEB_VERSUCHE = 5;      // danach zeigt die Seite den Hinweis, die Praxis anzurufen; der Link bleibt gültig
  var MERK_RUNDEN = 200000;
  /** Schlüssel zum Merken: aus dem Link-Anhang (Abdruck) und dem Geburtsdatum. Am festen Link ist der Anhang öffentlich – erst das Geburtsdatum schützt dort. */
  async function merkSchluessel(anhang, id, geb, salz, runden) {
    var roh = await krypto.subtle.importKey('raw', kodierer.encode('praxisherz-merken-v1|' + anhang + '|' + id + '|' + geb), 'PBKDF2', false, ['deriveKey']);
    return krypto.subtle.deriveKey({name: 'PBKDF2', hash: 'SHA-256', salt: salz, iterations: runden || MERK_RUNDEN}, roh, {name: 'AES-GCM', length: 256}, false, ['encrypt', 'decrypt']);
  }
  async function merkPacken(daten, schluessel) {
    var iv = krypto.getRandomValues(new Uint8Array(12));
    return {iv: b64(iv), ct: b64(await krypto.subtle.encrypt({name: 'AES-GCM', iv: iv}, schluessel, kodierer.encode(JSON.stringify(daten))))};
  }
  /** Wirft, wenn das Geburtsdatum nicht passt (AES-GCM erkennt den falschen Schlüssel). */
  async function merkOeffnen(paket, schluessel) {
    return JSON.parse(new TextDecoder().decode(await krypto.subtle.decrypt({name: 'AES-GCM', iv: vonB64(paket.iv)}, schluessel, vonB64(paket.ct))));
  }
  /** Bis wann gemerkt wird (Sekunden): 14 Tage ab dem Beginn (fester Link: ein Tag), nie länger als die Einladung gilt. */
  function merkBis(seit, ablauf, fest) { return Math.min(seit + (fest ? MERK_TAGE_FEST : MERK_TAGE) * 86400, ablauf || Infinity); }
  /** Noch ein falsches Geburtsdatum: Zahl am gemerkten Stand (bleibt auch nach dem Schließen der Seite); true = jetzt löschen. */
  function merkFalsch(d) { d.falsch = (d.falsch > 0 ? d.falsch : 0) + 1; return d.falsch >= MERK_VERSUCHE; }
  /** Nie auf dem Handy gemerkt: Unterschriften und Dokumente. */
  function nieMerken(b) { return b.typ === 'unterschrift' || b.typ === 'dokumente'; }
  /** Antworten zum Merken. */
  function merkAntworten(bogen, antworten) {
    var o = {};
    (bogen.bausteine || []).forEach(function (b) { if (!nieMerken(b) && !leer(b, antworten[b.id])) o[b.id] = antworten[b.id]; });
    return o;
  }
  /** Weiter an der gemerkten Stelle, aber nie hinter einer Unterschrift oder Dokumenten, die noch fehlen (nieMerken). */
  function merkStelle(bogen, antworten, pos, offen) {
    var f = folge(bogen, antworten, offen), n = Math.max(0, Math.min(pos, f.length));
    for (var i = 0; i < n; i++) if (nieMerken(f[i]) && leer(f[i], antworten[f[i].id])) return i;
    return n;
  }
  /**
   * Geburtsdatum aus dem Feld als JJJJ-MM-TT, sonst ''. Browser ohne Datumsfeld zeigen ein Textfeld: dort Tag, Monat, Jahr (1.4.1970). Ein zweistellig getipptes Jahr
   * (das Datumsfeld macht daraus 0070) gilt als unvollständig, nicht als falsches Datum.
   */
  function gebLesen(wert) {
    var w = String(wert || '').trim(), x = w.match(/^(\d{1,2})\s*[.\/ -]\s*(\d{1,2})\s*[.\/ -]\s*(\d{4})$/);
    if (x) w = x[3] + '-' + ('0' + x[2]).slice(-2) + '-' + ('0' + x[1]).slice(-2);
    if (!/^(19|20)\d{2}-\d{2}-\d{2}$/.test(w)) return '';
    var d = new Date(w + 'T00:00:00Z');
    return !isNaN(d) && d.toISOString().slice(0, 10) === w ? w : '';
  }
  /** Eigenes Handy? Nur dort wird gemerkt – nie am Tablet der Praxis und nicht an größeren Geräten, die sich mehrere Leute teilen können. */
  function eigenesHandy() {
    try { return window.matchMedia('(pointer: coarse)').matches && Math.min(window.screen.width, window.screen.height) < 600; } catch (e) { return false; }
  }
  /** Abgelaufenes wegräumen (auch von anderen Fragebögen dieser Praxis). */
  function merkAufraeumen() {
    try {
      Object.keys(window.localStorage).filter(function (k) { return k.indexOf(MERK) === 0; }).forEach(function (k) {
        var d = null;
        try { d = JSON.parse(window.localStorage.getItem(k)); } catch (e) { /* unlesbar: weg damit */ }
        if (!d || !(d.bis * 1000 > Date.now())) window.localStorage.removeItem(k);
      });
    } catch (e) { /* gesperrt */ }
  }

  // ---- Oberfläche -----------------------------------------------------------------------------------------------------------

  /** Vorschau im Editor der Praxis (iframe): zeigt die echte Seite, sendet und merkt nichts und nimmt dem Editor nie den Cursor weg. */
  var VORSCHAU = false;
  function vonSelbst(feld) { if (!VORSCHAU || document.hasFocus()) feld.focus(); }

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }
  function absaetze(text) {
    var f = document.createDocumentFragment();
    String(text || '').split(/\n{2,}|\r\n\r\n/).forEach(function (t) { if (t.trim()) { var p = el('p', 'text'); p.textContent = t.trim(); f.appendChild(p); } });
    return f;
  }
  function knopf(text, klasse, aktion) {
    var k = el('button', klasse, text);
    k.type = 'button';
    k.addEventListener('click', aktion);
    return k;
  }

  function start() {
    var main = document.getElementById('fb');
    if (!main) return;
    VORSCHAU = main.hasAttribute('data-vorschau');
    var basis = main.getAttribute('data-basis') || '';
    var id = main.getAttribute('data-id') || '';
    var fest = main.getAttribute('data-name') || '';      // fester Link der Praxis ohne Einladung; die Kennung kommt mit dem Bogen
    var adresse = basis + (fest ? '/n/' + fest : '/f/' + id);
    var abdruckSoll = (location.hash || '').replace(/^#/, '');
    var z = {daten: null, antworten: {}, stift: {}, geb: '', pos: -1, fertig: false, aufgabe: null, zahl: null, stamm: {}, roh: {}, vorbelegt: {}, getippt: false, alle: null, offen: {}, jetzt: '', frei: false, sperre: null, falsch: 0};
    // offen = selbst beantwortete Fragen mit schon bekanntem Stand, jetzt = gerade mit „Ändern“ geöffnete Frage, frei = Geburtsdatum eingegeben: erst dann stehen Titel und Einleitung da
    // sperre = {paket, kopf, geb, schluessel}: Der Bogen geht erst mit dem Geburtsdatum auf (z.daten.bogen fehlt bis dahin); falsch = Fehlversuche auf dieser Seite
    var tablet = VORSCHAU ? null : tabletLesen();
    if (!VORSCHAU) merkAufraeumen();
    // roh = Eingaben auf „Ihre Angaben“ (auch halbfertig), vorbelegt = was davon in Antworten vorgetragen wurde; m.offen = seit dem letzten Merken getippt
    var m = {uhr: 0, offen: false, angaben: false, geht: !VORSCHAU && !tablet && eigenesHandy(), lauf: 0, kette: Promise.resolve(), da: false, seit: 0, salz: null, geb: null, schluessel: null};
    function merkLesen() {
      if (!m.geht) return null;
      try {
        var d = JSON.parse(window.localStorage.getItem(MERK + id) || 'null');
        if (!d) return null;
        // Der Bogen hat sich seitdem geändert: Nummern von Antworten könnten jetzt etwas anderes bedeuten – lieber neu beginnen.
        if (d.stand !== (z.daten.stand || '') || !d.salz || !d.ct || !(merkBis(d.seit, z.daten.ablauf, fest) * 1000 > Date.now()) || d.falsch >= MERK_VERSUCHE) { window.localStorage.removeItem(MERK + id); return null; }
        return d;
      } catch (e) { return null; }
    }
    function merkVergessen() {
      clearTimeout(m.uhr); m.offen = m.angaben = false;
      m.lauf++; m.da = false; m.geb = null;      // schon begonnenes Merken schreibt danach nichts mehr
      try { window.localStorage.removeItem(MERK + id); } catch (e) { /* gesperrt */ }
    }
    /** Schlüssel für den gemerkten Stand; mit Sperre aus der schon gerechneten Ableitung, damit niemand zweimal wartet. */
    function merkSchluesselHier(geb, salz) {
      return z.sperre && z.sperre.geb === geb ? merkSchluessel(abdruckSoll, id, b64(z.sperre.schluessel), salz, 1) : merkSchluessel(abdruckSoll, id, geb, salz);
    }
    /**
     * Stand merken (nach jeder Karte und kurz nach dem Tippen). Auf „Ihre Angaben“ geht das, sobald das Geburtsdatum dasteht: Daraus entsteht der Schlüssel.
     * Geht es nicht (privates Fenster, Speicher voll), läuft der Bogen einfach ohne weiter.
     */
    function merkSchreiben() {
      clearTimeout(m.uhr);
      var geb = m.angaben ? z.roh.geburtsdatum || '' : z.geb;
      if (!m.geht || z.fertig || (m.angaben ? !gebGueltig(geb) : z.pos < 0)) return;
      var antworten = merkAntworten(z.daten.bogen, z.antworten);
      if (!Object.keys(antworten).length && !fest) return;
      m.offen = false;
      if (m.geb !== geb) { m.geb = geb; m.salz = krypto.getRandomValues(new Uint8Array(16)); m.seit = m.seit || Math.floor(Date.now() / 1000); m.schluessel = merkSchluesselHier(geb, m.salz); }
      var lauf = m.lauf, salz = b64(m.salz), schluessel = m.schluessel, inhalt = {antworten: antworten, offen: Object.keys(z.offen).length ? z.offen : undefined, pos: z.pos, sprache: SP, stamm: fest ? z.stamm : undefined, roh: fest ? z.roh : undefined, vorbelegt: fest ? z.vorbelegt : undefined, angaben: m.angaben || undefined};
      inhalt = JSON.parse(JSON.stringify(inhalt));      // Stand von jetzt, verschlüsselt wird gleich danach
      m.kette = m.kette.then(async function () {
        var paket = await merkPacken(inhalt, await schluessel);
        if (lauf !== m.lauf) return;
        window.localStorage.setItem(MERK + id, JSON.stringify({seit: m.seit, bis: merkBis(m.seit, z.daten.ablauf, fest), stand: z.daten.stand || '', salz: salz, iv: paket.iv, ct: paket.ct}));
        m.da = true;
        var zeile = main.querySelector('.merken');
        if (zeile) zeile.hidden = false;
      }).catch(function () { m.geht = false; m.da = false; var zeile = main.querySelector('.merken'); if (zeile) zeile.remove(); });
    }
    /** Beim Tippen und Antippen auf dieser Seite kurz danach merken; lesen übernimmt die Eingabe. */
    function merkBeimTippen(teil, lesen) {
      var bald = function () {
        if (!teil.isConnected) return;               // die Antwort hat schon zur nächsten Karte geführt
        z.getippt = m.offen = true;
        clearTimeout(m.uhr);
        if (m.geht) m.uhr = setTimeout(function () { if (teil.isConnected && !z.fertig) { lesen(); merkSchreiben(); } }, 500);
      };
      teil.addEventListener('input', bald);
      teil.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('button')) bald(); });
      m.jetzt = function () { if (m.geht && m.offen && teil.isConnected && !z.fertig) { lesen(); merkSchreiben(); } };
    }
    document.addEventListener('visibilitychange', function () { if (document.hidden && m.jetzt) m.jetzt(); });
    function gebGueltig(g) { return /^(19|20)\d{2}-\d{2}-\d{2}$/.test(g || '') && g <= new Date().toISOString().slice(0, 10); }
    function merkZeile() {
      if (!m.geht) return;
      var p = el('p', 'merken');
      p.appendChild(el('span', '', t('merken')));
      p.appendChild(merkKnopf());
      main.appendChild(p);
    }
    function merkKnopf() {
      var sicher = false;
      var k = knopf(t('m_loeschen'), 'klein', function () {
        if (!sicher) { sicher = true; k.textContent = t('m_sicher'); setTimeout(function () { sicher = false; k.textContent = t('m_loeschen'); }, 4000); return; }
        merkVergessen();
        m.seit = 0;
        z.antworten = {}; z.stift = {}; z.offen = {}; z.jetzt = ''; z.stamm = {}; z.roh = {}; z.vorbelegt = {}; z.getippt = false; z.geb = ''; z.pos = -1;
        startSeite();
      });
      return k;
    }
    schriftSetzen(schriftLesen(!!tablet));
    if (tablet) {
      if (/^\d{4}-\d{2}-\d{2}$/.test(tablet.geb || '')) z.geb = tablet.geb;
      var ruhe = null;
      var wecken = function () {
        clearTimeout(ruhe);
        ruhe = setTimeout(function () { tabletZurueck(tablet); }, z.fertig ? (z.halt ? 60000 : z.angebot ? 20000 : 8000) : 180000);
      };
      ['pointerdown', 'keydown', 'input'].forEach(function (n) { document.addEventListener(n, wecken, true); });
      wecken();
      z.wecken = wecken;
    }

    function leeren() { while (main.firstChild) main.removeChild(main.firstChild); window.scrollTo(0, 0); }
    function kopf(titel, unter, anteil) {
      var k = el('header', 'kopf');
      k.appendChild(schriftWahl(!!tablet));
      k.appendChild(el('b', '', (z.daten && z.daten.praxis) || 'Ihre Praxis'));
      k.appendChild(el('span', 'titel', titel));
      if (unter) k.appendChild(el('small', '', unter));
      if (anteil && anteil.m) {
        var sch = el('div', 'fort schritte');
        for (var n = 1; n <= anteil.m; n++) sch.appendChild(el('i', n < anteil.n ? 'da' : (n === anteil.n ? 'jetzt' : '')));
        sch.setAttribute('aria-hidden', 'true');
        k.appendChild(sch);
      }
      if (typeof anteil === 'number') {
        var f = el('div', 'fort');
        var i = el('i');
        i.style.width = Math.round(anteil * 100) + '%';
        f.appendChild(i);
        f.setAttribute('role', 'progressbar');
        f.setAttribute('aria-valuenow', String(Math.round(anteil * 100)));
        f.setAttribute('aria-valuemin', '0');
        f.setAttribute('aria-valuemax', '100');
        k.appendChild(f);
      }
      main.appendChild(k);
    }
    /** Kopf einer Fragenseite: „Schritt 3 von 10“, ohne Abschnitte wie bisher „Frage 7 von 35“. */
    function stand(pos, unter, anteil) {
      var x = schritte(z.daten.bogen, z.antworten, z.offen, pos);
      if (x) kopf(titel(), t('schritt', x), x); else kopf(titel(), unter, anteil);
    }
    function schloss() { main.appendChild(el('p', 'schloss', t('schloss'))); }
    function unten(zurueck, weiter, weiterText) {
      var u = el('nav', 'unten');
      if (zurueck) u.appendChild(knopf(t('zurueck'), 'zweit', zurueck));
      if (weiter) u.appendChild(knopf(weiterText || t('weiter'), 'haupt', weiter));
      main.appendChild(u);
      return u;
    }
    function fehler(text) {
      leeren();
      kopf('Fragebogen');
      var b = el('section', 'inhalt');
      b.appendChild(el('p', 'fehler', text));
      main.appendChild(b);
    }

    async function laden(code) {
      var r = await fetch(adresse + '/oeffnen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({code: code || ''})});
      var j = await r.json().catch(function () { return {}; });
      if (r.status === 403 && j.sms) { z.daten = {praxis: j.praxis || ''}; return codeSeite(j.fehler || ''); }
      if ((r.status === 404 || r.status === 410) && !fest) merkVergessen();
      z.code = code || '';
      if (!r.ok) return fehler(j.fehler || 'Der Fragebogen ist gerade nicht erreichbar. Bitte später erneut versuchen.');
      var passt = false;
      if (j.paket && !fest) {
        try {
          var k = await umschlagKopf(j.paket, abdruckSoll, id);
          z.sperre = k.runden ? {paket: j.paket, kopf: k, bewertung: j.bewertung === true, geb: null, schluessel: null} : null;
          j = {praxis: j.praxis, ablauf: j.ablauf, ticket: j.ticket, bits: j.bits, paket: j.paket, bewertung: j.bewertung};
          if (!z.sperre) uebernehmen(j, await umschlagOeffnen(j.paket, abdruckSoll, id, null), j.bewertung === true);
          passt = true;
        } catch (e) { /* falscher Schlüssel oder verändert */ }
      } else passt = !!abdruckSoll && await abdruck(j.schluessel) === abdruckSoll;
      if (!passt) return fehler('Dieser Link ist unvollständig oder verändert. Bitte öffnen Sie ihn genau so, wie Sie ihn von der Praxis bekommen haben (z. B. den QR-Code erneut scannen).');
      z.daten = j;
      anredeSetzen(j.bogen);
      z.zahl = null;
      z.aufgabe = rechnen(j.ticket, j.bits).then(function (n) { z.zahl = n; return n; });
      z.aufgabe.catch(function () {});
      if (fest) { id = String(j.id || ''); z.alle = j.bogen || {}; }
      if (tablet && z.sperre && z.geb) await aufschliessen(z.geb);      // am Tablet der Praxis steht das Geburtsdatum schon fest
      var gemerkt = merkLesen();
      if (gemerkt) weitermachenSeite(gemerkt); else startSeite();
    }

    function uebernehmen(daten, u, bewertung) {
      daten.titel = u.titel; daten.bogen = u.bogen; daten.schluessel = u.schluessel;
      if (daten.bogen && !bewertung) delete daten.bogen.bewertung;      // die Bewertung ist gerade nicht geöffnet
    }
    /** Bogen mit dem Geburtsdatum öffnen; false = passt nicht, null = dieser Browser kann den Schlüssel nicht berechnen. Ohne Sperre immer true (dann vergleicht die Praxis). */
    async function aufschliessen(geb) {
      if (!z.sperre || z.sperre.geb === geb) return true;
      var s;
      try { s = await gebSchluessel(abdruckSoll, id, geb, z.sperre.kopf.runden); } catch (e) { return null; }
      try {
        uebernehmen(z.daten, await umschlagOeffnen(z.sperre.paket, abdruckSoll, id, s), z.sperre.bewertung);
        z.sperre.geb = geb; z.sperre.schluessel = s;
        anredeSetzen(z.daten.bogen);
        z.falsch = 0;
        return true;
      } catch (e) { return false; }
    }
    /** aufschliessen() mit Rückmeldung: Knopf ruht so lange, danach steht hier, was nicht passt. null = es läuft schon eine Prüfung oder der Browser kann es nicht (zählt nicht als Versuch). */
    async function gebPruefen(geb, leiste, meld) {
      var k = leiste.lastChild, text = k.textContent;
      if (k.disabled) return null;
      if (!z.sperre) return true;
      k.disabled = true; k.textContent = t('g_moment'); meld.hidden = true; meld.textContent = '';
      var passt = await aufschliessen(geb);
      if (passt === false && await neuGeholt()) passt = await aufschliessen(geb);
      k.disabled = false; k.textContent = text;
      if (passt === null) { meld.textContent = t('g_browser'); meld.hidden = false; anrufen(meld, 'g_browser_ruf'); return null; }
      if (!passt) { z.falsch++; meld.textContent = t('g_falsch'); meld.hidden = false; anrufen(meld); }
      return passt;
    }
    /** Hat die Praxis das Geburtsdatum inzwischen berichtigt, liegt ein neues Paket bereit: holen, damit niemand den Link neu öffnen muss. true = es ist ein anderes. */
    async function neuGeholt() {
      var stopp = typeof AbortController === 'function' ? new AbortController() : null, uhr = setTimeout(function () { if (stopp) stopp.abort(); }, 6000);      // schlechtes Netz: nicht ewig „Einen Moment …“
      try {
        var r = await fetch(adresse + '/oeffnen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({code: z.code}), signal: stopp ? stopp.signal : undefined});
        var j = r.ok ? await r.json() : {};
        if (!j.paket || j.paket.ct === z.sperre.paket.ct) return false;
        var k = await umschlagKopf(j.paket, abdruckSoll, id);
        if (!k.runden) return false;
        z.sperre = {paket: j.paket, kopf: k, bewertung: j.bewertung === true, geb: null, schluessel: null};
        z.daten.ablauf = j.ablauf;
        return true;
      } catch (e) { return false; } finally { clearTimeout(uhr); }
    }
    /** Nach fünf Versuchen (oder gleich, mit eigenem Text): „Bitte rufen Sie die Praxis an“; eingeben lässt sich trotzdem weiter. */
    function anrufen(hinter, text) {
      if (!z.sperre || tablet || (!text && z.falsch < GEB_VERSUCHE) || main.querySelector('.anrufen')) return;
      var k = el('div', 'anrufen'), nr = z.sperre.kopf.telefon;
      k.setAttribute('role', 'alert');
      k.appendChild(el('p', '', t(text || 'g_anrufen')));
      if (nr) { var a = el('a', '', t('g_nummer', {nr: '\u200e' + nr + '\u200e'}));      // Marke „links nach rechts“: sonst dreht der arabische Text die Zifferngruppen um
        a.href = 'tel:' + nr.replace(/\(0\)/, '').replace(/[^\d+]/g, ''); k.appendChild(a); }
      hinter.parentNode.insertBefore(k, hinter.nextSibling);
    }

    /** Auf diesem Handy schon angefangen: erst das Geburtsdatum, dann geht es an derselben Stelle weiter. */
    function weitermachenSeite(d) {
      leeren();
      sprachAnzeigen();
      kopf(titel());
      var ohneGeb = (z.daten.bogen || {}).ohne_geb === true;
      var b = el('section', 'inhalt');
      b.appendChild(el('h2', '', titel()));
      b.appendChild(absaetze(t(ohneGeb ? 'm_da_ohne' : 'm_da')));
      var g = el('input');
      if (!ohneGeb) b.appendChild(gebFeld(g, t('s_geb')));
      var meld = el('p', 'fehler');
      meld.hidden = true;
      meld.id = 'geb-meldung';      // beschreibt das Feld (gebFeld)
      meld.setAttribute('role', 'alert');
      b.appendChild(meld);
      b.appendChild(merkKnopf());
      main.appendChild(b);
      schloss();
      var los = async function () {
        var geb = ohneGeb ? '' : gebLesen(g.value), salz = vonB64(d.salz), inhalt;
        if (!ohneGeb && !geb) { meld.textContent = t('geb_fehlt'); meld.hidden = false; g.focus(); return; }
        var passt = await gebPruefen(geb, leiste, meld);
        if (passt === null) return;
        var schluessel = passt ? merkSchluesselHier(geb, salz) : null;
        try {
          if (!passt) throw new Error();
          try { inhalt = await merkOeffnen(d, await schluessel); } catch (e) {
            if (!z.sperre) throw e;
            schluessel = merkSchluessel(abdruckSoll, id, geb, salz);      // angefangen, bevor die Praxis das Geburtsdatum nachgetragen hat: noch ohne Sperre gemerkt
            inhalt = await merkOeffnen(d, await schluessel);
          }
        } catch (e) {
          if (passt && z.sperre) { merkVergessen(); m.seit = 0; z.geb = geb; losgehen(); vonVorn(); return; }      // richtiges Datum, aber der gemerkte Stand gehört nicht dazu: von vorn
          if (merkFalsch(d)) { merkVergessen(); m.seit = 0; z.falsch = Math.max(z.falsch, GEB_VERSUCHE); startSeite(t('g_zu_oft')); return; }
          try { window.localStorage.setItem(MERK + id, JSON.stringify(d)); } catch (x) { /* gesperrt */ }
          if (!z.sperre) meld.textContent = t('m_falsch');
          meld.hidden = false; g.focus(); return;
        }
        if (d.falsch) { delete d.falsch; try { window.localStorage.setItem(MERK + id, JSON.stringify(d)); } catch (x) { /* gesperrt */ } }
        z.frei = true;
        m.geb = z.geb = geb; m.salz = salz; m.seit = d.seit; m.schluessel = schluessel; m.da = true;
        sprachSetzen(inhalt.sprache);
        sprachAnzeigen();
        z.antworten = inhalt.antworten || {};
        z.offen = inhalt.offen || {};
        if (fest) {
          z.stamm = inhalt.stamm || {}; z.roh = inhalt.roh || {}; z.vorbelegt = inhalt.vorbelegt || {};
          if (gebGueltig(z.stamm.geburtsdatum)) stammAnwenden();
          if (inhalt.angaben || !gebGueltig(z.stamm.geburtsdatum)) { stammSeite(); return; }
        }
        z.pos = merkStelle(z.daten.bogen, z.antworten, inhalt.pos || 0, z.offen);
        frage();
      };
      if (!ohneGeb) g.addEventListener('keydown', function (e) { if (e.key === 'Enter') los(); });
      var leiste = unten(null, los, t('m_weiter'));
    }
    /** Oben auf der ersten Seite sagen, warum das Angefangene weg ist. */
    function vonVorn() {
      var s = main.querySelector('.inhalt'), p = el('p', 'hinweis', t('g_vorn'));
      p.setAttribute('role', 'status');
      s.insertBefore(p, s.firstChild);
    }
    function gebFeld(eingabe, text) {
      var l = el('label', 'feld');
      l.appendChild(el('span', '', text));
      eingabe.type = 'date';
      if (eingabe.type !== 'date') eingabe.placeholder = '31.12.1970';      // Browser ohne Datumsfeld
      eingabe.max = new Date().toISOString().slice(0, 10);
      eingabe.setAttribute('aria-describedby', 'geb-meldung');
      l.appendChild(eingabe);
      return l;
    }

    function codeSeite(meldung) {
      leeren();
      kopf('Fragebogen', 'Code');
      var b = el('section', 'inhalt');
      b.appendChild(el('h2', '', 'Bitte geben Sie den Code aus der SMS ein'));
      b.appendChild(el('p', 'hinweis', 'Ihre Praxis hat Ihnen einen sechsstelligen Code per SMS geschickt.'));
      var l = el('label', 'feld');
      l.appendChild(el('span', '', 'Code'));
      var i = el('input');
      i.inputMode = 'numeric';
      i.autocomplete = 'one-time-code';
      i.maxLength = 8;
      l.appendChild(i);
      b.appendChild(l);
      if (meldung) b.appendChild(el('p', 'fehler', meldung));
      main.appendChild(b);
      var los = function () { if (i.value.trim()) laden(i.value.trim()); };
      i.addEventListener('keydown', function (e) { if (e.key === 'Enter') los(); });
      unten(null, los, 'Weiter');
      i.focus();
    }

    /** Muss auf dieser Seite noch das Geburtsdatum her, bevor etwas über den Bogen dasteht? Am festen Link nicht (den kennt jeder), am Tablet der Praxis und ohne Geburtsdatum ist es schon geklärt. */
    function verdeckt() { return !z.frei && !fest && !tablet && !VORSCHAU && (z.daten.bogen || {}).ohne_geb !== true; }
    function titel() {
      if (verdeckt()) return t('g_titel');
      var sp = SP !== 'de' && z.daten.bogen && z.daten.bogen.sprachen && z.daten.bogen.sprachen[SP];
      return (sp && sp.titel) || z.daten.titel || 'Fragebogen';
    }
    function sprachAnzeigen() {
      main.setAttribute('lang', SP);
      main.setAttribute('dir', SP === 'ar' ? 'rtl' : 'ltr');
    }

    /** Eigene Einleitung der Praxis in der gewählten Sprache, '' = keine. */
    function einleitung() {
      var bogen = z.daten.bogen || {}, sp = SP !== 'de' && bogen.sprachen && bogen.sprachen[SP];
      return (sp && sp.einleitung) || bogen.einleitung || '';
    }
    function fragenZahl() {
      var bogen = z.daten.bogen || {}, n = (bogen.bausteine || []).filter(function (x) { return x.typ !== 'info'; }).length;
      return n ? t(fest || (bogen.bausteine || []).some(function (x) { return x.wenn; }) ? 'bis_zu' : 'fragen', {n: n}) : '';
    }
    /** Nach dem Geburtsdatum: Titel, Einleitung der Praxis und Zahl der Fragen (nur mit eigener Einleitung, sonst gleich die erste Frage). */
    function einleitungSeite() {
      leeren();
      sprachAnzeigen();
      z.pos = -1;
      kopf(titel());
      var b = el('section', 'inhalt'), zahl = fragenZahl();
      b.appendChild(el('h2', '', titel()));
      b.appendChild(absaetze(einleitung()));
      if (zahl) b.appendChild(el('p', 'hinweis', zahl));
      main.appendChild(b);
      schloss();
      unten(function () { startSeite(); }, function () { z.pos = 0; frage(); }, t('weiter'));
    }

    /** Geburtsdatum steht (und passt): Einleitung der Praxis, sonst gleich die erste Frage. */
    function losgehen() {
      var zu = verdeckt();
      z.frei = true;
      if (zu && einleitung()) { einleitungSeite(); return; }
      z.pos = 0;
      frage();
    }

    function startSeite(meldung) {
      z.frei = false;
      leeren();
      m.angaben = false; m.jetzt = null;
      sprachAnzeigen();
      if (fest) { z.daten.bogen = z.alle; z.pos = -1; }
      var bogen = z.daten.bogen || {};
      kopf(titel());
      var b = el('section', 'inhalt');
      // Sprachwahl, wenn die Praxis Sprachfassungen angelegt hat
      var codes = ['de'].concat((z.sperre ? z.sperre.kopf.sprachen : Object.keys(bogen.sprachen || {})).filter(function (c) { return SPRACHEN[c]; }));
      if (codes.length > 1) {
        var wahl = el('div', 'sprachen');
        wahl.setAttribute('role', 'group');
        wahl.setAttribute('aria-label', t('sprache'));
        codes.forEach(function (c) {
          var k = el('button', 'sprache', SPRACHEN[c]);
          k.type = 'button';
          k.setAttribute('lang', c);
          k.setAttribute('aria-pressed', String(c === SP));
          k.addEventListener('click', function () { sprachSetzen(c); startSeite(); });
          wahl.appendChild(k);
        });
        b.appendChild(wahl);
      }
      var zu = verdeckt();
      b.appendChild(el('h2', '', titel()));
      if (!zu) b.appendChild(absaetze(einleitung() || t('einleitung')));
      var datum = new Date(z.daten.ablauf * 1000).toLocaleDateString(SP === 'de' ? 'de-DE' : SP);
      b.appendChild(el('p', 'hinweis', [zu ? '' : fragenZahl(), fest ? '' : t('gueltig', {d: datum}), m.geht ? t('merken') : ''].filter(Boolean).join(' · ')));
      if (meldung) { var gesagt = el('p', 'fehler', meldung); gesagt.setAttribute('role', 'alert'); b.appendChild(gesagt); }
      if (fest) {
        // Fester Link: Mit dieser Antwort geht es gleich weiter; eine Rückmeldung, ob die Praxis die Person kennt, gibt es nie.
        b.appendChild(el('h3', 'schon', t('s_schon')));
        var schon = el('div', 'wahl');
        [[false, t('ja')], [true, t('s_neu')]].forEach(function (x) {
          var k = el('button', 'option', x[1]);
          k.type = 'button';
          k.setAttribute('aria-pressed', String(z.stamm.neu === x[0]));
          k.addEventListener('click', function () { z.stamm.neu = x[0]; stammSeite(); });
          schon.appendChild(k);
        });
        b.appendChild(schon);
        main.appendChild(b);
        schloss();
        return;
      }
      // Ohne Geburtsdatum (z. B. Anmeldung zur Lehrpraxis): die Praxis kennt es nicht und fragt nicht danach.
      var ohneGeb = bogen.ohne_geb === true;
      var g = el('input');
      if (!ohneGeb) {
        b.appendChild(gebFeld(g, t('geb')));
        g.value = z.geb;
      }
      var meld = el('p', 'fehler');
      meld.hidden = true;
      meld.id = 'geb-meldung';      // beschreibt das Feld (gebFeld)
      meld.setAttribute('role', 'alert');
      b.appendChild(meld);
      anrufen(meld);
      main.appendChild(b);
      schloss();
      var leiste = unten(null, async function () {
        var geb = ohneGeb ? '' : gebLesen(g.value);
        if (!ohneGeb && !geb) { meld.textContent = t('geb_fehlt'); meld.hidden = false; g.focus(); return; }
        var passt = await gebPruefen(geb, leiste, meld);
        if (!passt) { if (passt === false) g.focus(); return; }
        z.geb = geb;
        losgehen();
      }, t('beginnen'));
    }

    /** Bogen für die angegebene Person: passende Fragen, dazu Handynummer, E-Mail und Anschrift dort vorbelegt, wo der Bogen noch einmal danach fragt. */
    function stammAnwenden() {
      z.geb = z.stamm.geburtsdatum;
      z.daten.bogen = fuerPatient(z.alle, z.stamm.geschlecht || '', alterAm(z.geb, new Date()));
      var vor = z.alle.vorbelegen || {};
      Object.keys(vor).forEach(function (f) {
        // Berichtigte Angaben gelten auch für die Antwort, solange dort noch der vorgetragene Wert steht; was jemand selbst geändert hat, bleibt.
        var da = z.antworten[vor[f]];
        if (da !== undefined ? da !== z.vorbelegt[f] : z.vorbelegt[f] === z.stamm[f]) return;
        if (z.stamm[f]) z.antworten[vor[f]] = z.vorbelegt[f] = z.stamm[f];
        else if (da !== undefined) { delete z.antworten[vor[f]]; delete z.vorbelegt[f]; }
      });
    }

    /** Fester Link: Angaben zur Person; Neue geben zusätzlich an, was die Praxis zum Anlegen braucht. */
    function stammSeite(zurUebersicht) {
      leeren();
      sprachAnzeigen();
      var neu = z.stamm.neu === true;
      kopf(titel(), t(neu ? 's_angaben' : 's_wer'), 0);
      var b = el('section', 'inhalt');
      b.appendChild(el('h2', '', t(neu ? 's_angaben' : 's_wer')));
      b.appendChild(el('p', 'hinweis', t('s_hinweis')));
      var lesen = [];
      m.angaben = true;
      var alt = function (f) { var w = z.roh[f] !== undefined ? z.roh[f] : z.stamm[f]; return typeof w === 'string' ? w : ''; };
      /** Eingaben festhalten, auch halbfertig (Zurück, Weitermachen). */
      var festhalten = function () { lesen.forEach(function (x) { z.roh[x.f === 'geb' ? 'geburtsdatum' : x.f] = x.wert(); }); };
      var text = function (f, auto, max, frei, typ) {
        var i = el('input'), l;
        i.maxLength = max;
        i.autocomplete = auto;
        i.name = f;
        if (typ === 'geb') l = gebFeld(i, t('s_geb'));
        else {
          l = el('label', 'feld');
          var n = el('span', '', t('s_' + f));
          if (frei) n.appendChild(el('small', '', ' (' + t('s_freiwillig') + ')'));
          l.appendChild(n);
          l.appendChild(i);
          if (typ) i.type = typ;
          if (f === 'plz') i.inputMode = 'numeric';
        }
        i.value = alt(f === 'geb' ? 'geburtsdatum' : f);
        i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); weiter(); } });
        lesen.push({f: f, i: i, frei: frei, wert: function () { return i.value.trim(); }});
        return l;
      };
      var wahl = function (f, name, liste) {
        var g = el('div', 'feld');
        g.appendChild(el('span', '', name));
        var w = el('div', 'wahl status');
        w.setAttribute('role', 'group');
        w.setAttribute('aria-label', name);
        var wert = alt(f);
        liste.forEach(function (x) {
          var k = el('button', 'option', x[1]);
          k.type = 'button';
          k.setAttribute('aria-pressed', String(wert === x[0]));
          k.addEventListener('click', function () { wert = x[0]; w.querySelectorAll('button').forEach(function (y) { y.setAttribute('aria-pressed', String(y === k)); }); });
          w.appendChild(k);
        });
        g.appendChild(w);
        lesen.push({f: f, i: w.firstChild, name: name, wert: function () { return wert; }});
        return g;
      };
      var paar = function (x, y) { var d = el('div', 'paar'); d.appendChild(x); d.appendChild(y); return d; };
      b.appendChild(text('vorname', 'given-name', 60));
      b.appendChild(text('nachname', 'family-name', 60));
      b.appendChild(text('geb', 'bday', 10, false, 'geb'));
      if (neu) {
        b.appendChild(wahl('geschlecht', t('s_geschlecht'), [['w', t('s_w')], ['m', t('s_m')], ['d', t('s_d')]]));
        b.appendChild(text('strasse', 'street-address', 100));
        b.appendChild(paar(text('plz', 'postal-code', 10), text('ort', 'address-level2', 60)));
        b.appendChild(text('handy', 'tel', 30, false, 'tel'));
        b.appendChild(text('email', 'email', 254, true, 'email'));
        if (z.alle.versicherung_fragen) b.appendChild(wahl('versicherung', t('s_vers'), [['gesetzlich', t('s_gesetzlich')], ['privat', t('s_privat')]]));
      }
      var meld = el('p', 'fehler');
      meld.hidden = true;
      meld.id = 'geb-meldung';      // beschreibt das Feld (gebFeld)
      meld.setAttribute('role', 'alert');
      b.appendChild(meld);
      main.appendChild(b);
      schloss();
      merkZeile();
      var zeile = main.querySelector('.merken');
      if (zeile) zeile.hidden = !m.da;              // erst versprechen, wenn wirklich etwas gemerkt ist (dafür muss das Geburtsdatum dastehen)
      merkBeimTippen(b, festhalten);
      // Am PC gleich ins erste leere Feld (am Handy ginge sofort die Tastatur auf)
      try { if (window.matchMedia('(pointer: fine)').matches) (lesen.filter(function (x) { return !x.wert(); })[0] || lesen[0]).i.focus(); } catch (e) { /* egal */ }
      /** Angaben prüfen: {s: …} oder {falsch: [Feld, Text]}. */
      var angaben = function () {
        var s = {neu: neu}, falsch = null;
        lesen.forEach(function (x) {
          var w = x.wert(), f = x.f === 'geb' ? 'geburtsdatum' : x.f;
          if (falsch) return;
          if (w === '') { if (!x.frei) falsch = [x, x.f === 'geb' ? t('geb_fehlt') : t('s_fehlt', {f: x.name || t('s_' + x.f)})]; return; }
          var fehl = f === 'geburtsdatum' ? (gebGueltig(w) ? '' : t('geb_fehlt'))
            : f === 'handy' ? pruefen({typ: 'telefon'}, w) : f === 'email' ? pruefen({typ: 'email'}, w)
              : f === 'plz' && !/^[A-Za-z0-9 -]{3,10}$/.test(w) ? t('s_fehlt', {f: t('s_plz')}) : '';
          if (fehl) falsch = [x, fehl]; else s[f] = w;
        });
        return {s: s, falsch: falsch};
      };
      var annehmen = function (s) { festhalten(); z.stamm = s; m.angaben = false; stammAnwenden(); };
      var weiter = function () {
        var a = angaben();
        if (a.falsch) { meld.textContent = a.falsch[1]; meld.hidden = false; a.falsch[0].i.focus(); return; }
        annehmen(a.s);
        z.pos = -1; z.jetzt = '';
        if (zurUebersicht === true) uebersicht(); else weiterGehen();
      };
      unten(function () {
        if (zurUebersicht !== true) { festhalten(); startSeite(); return; }
        // Aus der Übersicht geöffnet: dorthin zurück. Vollständige Änderungen gelten (wie bei den Fragen), Halbfertiges nicht.
        var a = angaben();
        if (a.falsch) { z.roh = {}; m.angaben = false; } else annehmen(a.s);
        uebersicht();
      }, weiter, t('weiter'));
    }

    /** Fester Link: Diese Angabe steht schon auf der ersten Seite („Ihre Angaben“). Sie geht mit, wird aber nicht noch einmal gefragt; ändern lässt sie sich in der Übersicht. */
    function schonDa(b) {
      var vor = fest && z.stamm.neu === true && z.alle && z.alle.vorbelegen || {};
      return Object.keys(vor).some(function (f) { return vor[f] === b.id && !!z.stamm[f] && z.antworten[b.id] === z.stamm[f] && !pruefen(b, z.antworten[b.id]); });
    }
    function ueberspringen(b) { return !!b && b.seite !== 'kontakt' && schonDa(b); }
    function weiterGehen() {
      var f = folge(z.daten.bogen, z.antworten, z.offen);
      if (z.jetzt) {
        // Mit „Ändern“ geöffnet: zurück zu den übrigen Zeilen, falls dort noch mehr steht
        z.jetzt = '';
        if ([f[z.pos - 1], f[z.pos + 1]].some(function (x) { return x && alsZeile(z.daten.bogen, z.antworten, z.offen, x); })) { frage(); return; }
      }
      z.zeigen = '';
      do z.pos++; while (ueberspringen(f[z.pos]));
      if (z.pos >= f.length) uebersicht(); else frage();
    }
    /** „Ändern“ an Zeile i. Gehören ein Text oder eine Unterschrift dazu, beginnt der Patient beim Text und antwortet neu; sonst öffnet sich nur die Frage. */
    function aendern(b, i) {
      z.pos = i;
      if (!(z.daten.bogen.bausteine || []).some(function (x) { return x.zu === b.id; })) { z.jetzt = b.id; frage(); return; }
      z.offen[b.id] = true; delete z.antworten[b.id];
      folge(z.daten.bogen, z.antworten, z.offen).some(function (x, n) { if (x.id !== b.id && x.zu !== b.id) return false; z.pos = n; return true; });
      frage();
    }
    /** Vom Text einer geöffneten, noch nicht neu beantworteten Einwilligung zurück: Dann gilt wieder der gespeicherte Stand. */
    function dochNicht() {
      var f = folge(z.daten.bogen, z.antworten, z.offen), x = f[z.pos], b = x && x.zu && f.filter(function (y) { return y.id === x.zu; })[0];
      if (!b || x.typ !== 'info' || !istBekannt(b) || !z.offen[b.id] || !leer(b, z.antworten[b.id]) || (f[z.pos - 1] && f[z.pos - 1].zu === b.id)) return false;
      delete z.offen[b.id]; z.antworten[b.id] = b.bekannt;
      z.pos = folge(z.daten.bogen, z.antworten, z.offen).indexOf(b);
      return true;
    }
    function zurueckGehen() {
      if (z.jetzt) { z.jetzt = ''; frage(); return; }
      if (dochNicht()) { frage(); return; }
      var davor = folge(z.daten.bogen, z.antworten, z.offen);
      do z.pos--; while (ueberspringen(davor[z.pos]));
      if (z.pos < 0) { z.pos = -1; if (fest) stammSeite(); else if (z.frei && einleitung() && !tablet && !VORSCHAU && z.daten.bogen.ohne_geb !== true) einleitungSeite(); else startSeite(); } else frage();
    }

    /** Nur Vorschau: dem Editor sagen, welche Frage gerade zu sehen ist. */
    function melden(frageId) { if (VORSCHAU) window.parent.postMessage({typ: 'fb-vorschau-frage', id: frageId}, location.origin); }
    /** Nur Vorschau: Bogen, Antworten auf die Fragen davor und die gezeigte Frage kommen vom Editor ('' = erste Seite). */
    function vorschau() {
      window.addEventListener('message', function (e) {
        var d = e.data;
        if (e.origin !== location.origin || e.source !== window.parent || !d || d.typ !== 'fb-vorschau') return;
        z.daten = {praxis: d.praxis, titel: d.titel, bogen: d.bogen, ablauf: Math.floor(Date.now() / 1000) + 14 * 86400};
        anredeSetzen(d.bogen);
        z.antworten = d.antworten || {};
        z.offen = {}; z.jetzt = '';
        z.pos = -1;
        folge(z.daten.bogen, z.antworten, z.offen).forEach(function (b, i) { if (b.id === d.frage) z.pos = i; });
        z.ziel = d.frage || ''; z.zeigen = '';
        if (z.pos < 0) startSeite(); else frage();
      });
      window.parent.postMessage({typ: 'fb-vorschau-da'}, location.origin);
    }

    /** Eine gemerkte andere Antwort (Zwischenstand einer älteren Seite) hat der Patient selbst gegeben. Bestätigtes, dem der Patient inzwischen an anderer Stelle widersprochen hat, gilt nicht mehr: Die Frage kommt noch einmal. */
    function bekanntPruefen() {
      (z.daten.bogen.bausteine || []).forEach(function (b) { if (istBekannt(b) && !leer(b, z.antworten[b.id]) && z.antworten[b.id] !== b.bekannt) z.offen[b.id] = true; });
      (z.daten.bogen.bausteine || []).forEach(function (b) {
        if (istBekannt(b) && !z.offen[b.id] && z.antworten[b.id] === b.bekannt && widersprochen(z.daten.bogen, z.antworten, z.offen, b)) delete z.antworten[b.id];
      });
    }
    function zeileHier(i) {
      var x = folge(z.daten.bogen, z.antworten, z.offen)[i];
      return x && alsZeile(z.daten.bogen, z.antworten, z.offen, x) ? x : null;
    }

    /** Schon Festgelegtes: alle aufeinanderfolgenden Punkte auf einem Bildschirm, je Zeile der Stand und „Ändern“. „Weiter“ genügt. */
    function bekanntSeite() {
      var bg = z.daten.bogen, von = z.pos, bis = z.pos, zeilen = [], b;
      while (von > 0 && zeileHier(von - 1) && zeileHier(von - 1).seite !== 'kontakt') von--;
      z.pos = von;
      // Der gezeigte Stand gilt als Antwort; daran können Folgefragen hängen, deshalb nach jeder Zeile neu nachsehen.
      for (bis = von; (b = zeileHier(bis)) && b.seite !== 'kontakt'; bis++) {
        if (!z.offen[b.id]) z.antworten[b.id] = b.bekannt;
        zeilen.push(b);
      }
      bis--;
      melden(zeilen[0].id);
      var f = folge(bg, z.antworten, z.offen), fragen = f.filter(function (x) { return x.typ !== 'info'; });
      var erste = fragen.indexOf(zeilen[0]) + 1;
      leeren();
      stand(von, t('frage', {n: zeilen.length > 1 ? erste + '–' + (erste + zeilen.length - 1) : erste, m: fragen.length}), von / f.length);
      var s = el('section', 'inhalt');
      s.appendChild(el('h2', '', t('b_titel')));
      s.appendChild(el('p', 'hinweis', t('b_hinweis', {w: t('weiter')})));
      var liste = el('ul', 'bekannt');
      zeilen.forEach(function (x, i) {
        var li = el('li'), k, text = el('div', 'stand'), zeile = el('p', 'was'), name = x.thema && WOERTER.de['b_' + x.thema] ? t('b_' + x.thema) : '';
        zeile.appendChild(el('span', '', (name || txt(bg, x, 'frage')) + ': '));
        zeile.appendChild(el('b', '', antwortText(x, z.antworten[x.id], bg)));
        text.appendChild(zeile);
        if (name) text.appendChild(el('p', 'wortlaut', txt(bg, x, 'frage')));
        if (x.hilfe) text.appendChild(el('p', 'wortlaut', txt(bg, x, 'hilfe')));
        k = knopf(t('b_aendern'), 'aendern', function () { aendern(x, von + i); });
        k.setAttribute('aria-label', t('b_aendern') + ': ' + (name || txt(bg, x, 'frage')));
        li.appendChild(text);
        li.appendChild(k);
        liste.appendChild(li);
      });
      s.appendChild(liste);
      main.appendChild(s);
      schloss();
      m.angaben = false; m.jetzt = null;
      merkZeile();
      merkSchreiben();
      unten(zurueckGehen, function () { z.pos = bis; weiterGehen(); }, t('weiter'));
    }

    /**
     * Kontakt und Einwilligungen: alles auf einem Bildschirm, ein Tipp für „Ja, mit allem einverstanden“. Schon Festgelegtes steht als Zeile mit „Ändern“ da und
     * gilt ohne Tipp als bestätigt. auf = Kennungen, die mit „Ändern“ geöffnet wurden.
     */
    function kontaktSeite(meldung, auf, stelle) {
      var bg = z.daten.bogen, f = folge(bg, z.antworten, z.offen), teil = kontaktTeil(bg, z.antworten, z.offen, z.pos), fehlerId = meldung && f[z.pos] ? f[z.pos].id : '', erste = !auf;
      melden(f[z.pos].id);
      auf = auf || {};
      teil.liste.forEach(function (b) {
        if (!leer(b, z.antworten[b.id]) || b.typ !== 'auswahl') return;
        if (alsZeile(bg, z.antworten, z.offen, b)) z.antworten[b.id] = b.bekannt;
        else if (typeof b.vorwahl === 'number' && (b.optionen || [])[b.vorwahl]) z.antworten[b.id] = b.vorwahl;     // Vorbelegung der Praxis
      });
      teil = kontaktTeil(bg, z.antworten, z.offen, teil.von);
      z.pos = teil.von;
      f = folge(bg, z.antworten, z.offen);
      var doppelt = function (x) { return schonDa(x) && z.zeigen !== x.id && fehlerId !== x.id; };       // steht schon auf der ersten Seite; aus der Übersicht geöffnet erscheint es hier
      var fragen = f.filter(function (x) { return x.typ !== 'info' && !doppelt(x); }), hier = teil.liste.filter(function (x) { return x.typ !== 'info' && !doppelt(x); }), nr = fragen.indexOf(hier[0]) + 1;
      var oben = window.scrollY;
      leeren();
      stand(teil.von, t('frage', {n: hier.length > 1 ? nr + '–' + (nr + hier.length - 1) : nr, m: fragen.length}), teil.von / f.length);
      var s = el('section', 'inhalt kontakt');
      s.appendChild(el('h2', '', t('k_titel')));
      var meld = {}, felder = {};
      function lesen() { Object.keys(felder).forEach(function (n) { var w = felder[n].value.trim(); if (w) z.antworten[n] = w; else delete z.antworten[n]; }); }
      /** Nach einer Wahl neu zeichnen: Weitere Zeilen können dazukommen; Bildlauf und Fokus bleiben. */
      function neu(id) { lesen(); z.pos = teil.von; merkSchreiben(); kontaktSeite('', auf, id); }
      teil.liste.forEach(function (b) {
        if (doppelt(b)) return;
        if (b.typ === 'info') { var i = el('div', 'klausel'); i.appendChild(absaetze(txt(bg, b, 'text'))); s.appendChild(i); return; }
        var reihe = el('div', 'k-zeile'), name = el(b.typ === 'auswahl' ? 'p' : 'label', 'k-frage', txt(bg, b, 'frage'));
        name.id = 'k-' + b.id;
        var m1 = meld[b.id] = el('p', 'fehler'); m1.hidden = true; m1.setAttribute('role', 'alert');
        if (b.typ !== 'auswahl') {
          var e = felder[b.id] = el('input', 'eingabe');
          e.id = 'kf-' + b.id; name.htmlFor = e.id;
          e.type = b.typ === 'email' ? 'email' : 'tel'; e.autocomplete = b.typ === 'email' ? 'email' : 'tel'; e.maxLength = b.typ === 'email' ? 254 : 30;
          e.value = z.antworten[b.id] === undefined ? '' : String(z.antworten[b.id]);
          e.addEventListener('input', function () { m1.hidden = true; });
          e.addEventListener('keydown', function (x) { if (x.key === 'Enter') { x.preventDefault(); weiter(); } });
          reihe.appendChild(name); reihe.appendChild(e);
        } else if (istBekannt(b) && !auf[b.id] && !z.offen[b.id] && z.antworten[b.id] === b.bekannt) {
          var k = knopf(t('b_aendern'), 'aendern', function () { auf[b.id] = true; neu(b.id); });
          k.setAttribute('aria-label', t('b_aendern') + ': ' + name.textContent);
          reihe.classList.add('fest');
          name.appendChild(el('b', '', ' ' + antwortText(b, z.antworten[b.id], bg)));
          reihe.appendChild(name); reihe.appendChild(k);
        } else {
          var texte = (b.optionen || []).map(function (o, n) { return optText(bg, b, n); }), kurz = texte.length === 2 && texte.join('').length <= 14;
          var g = el('div', 'k-wahl' + (kurz ? ' kurz' : ''));
          g.setAttribute('role', 'group'); g.setAttribute('aria-labelledby', name.id);
          texte.forEach(function (text, n) {
            var o = el('button', 'option' + (kurz ? ' halb' : ''), text);
            o.type = 'button'; o.setAttribute('aria-pressed', String(z.antworten[b.id] === n)); o.setAttribute('data-k', b.id + ':' + n);
            o.addEventListener('click', function () { z.antworten[b.id] = n; if (istBekannt(b)) z.offen[b.id] = true; neu(b.id + ':' + n); });
            g.appendChild(o);
          });
          if (kurz) reihe.classList.add('neben');
          reihe.appendChild(name); reihe.appendChild(g);
        }
        reihe.appendChild(m1);
        s.appendChild(reihe);
      });
      var ja = teil.liste.filter(function (b) { return typeof b.ja === 'number'; }), offenes = Object.keys(einverstanden(teil.liste, z.antworten)).length;
      if (ja.length > 1 && (offenes || z.k_alles)) {
        var alles = knopf(t('k_alles'), 'k-alles', function () {
          lesen();
          var o = einverstanden(teil.liste, z.antworten);
          Object.keys(o).forEach(function (n) { z.antworten[n] = o[n]; });
          z.k_alles = true;
          neu('alles');
        });
        var alleJa = !offenes && ja.every(function (b) { return z.antworten[b.id] === b.ja; });
        alles.setAttribute('aria-pressed', String(alleJa)); alles.setAttribute('data-k', 'alles');
        if (offenes || alleJa) s.appendChild(alles);
      }
      main.appendChild(s);
      schloss();
      m.angaben = false;
      merkZeile();
      merkSchreiben();
      merkBeimTippen(s, lesen);
      function zeigen(id, text) {
        Object.keys(meld).forEach(function (n) { meld[n].hidden = n !== id; if (n === id) meld[n].textContent = text; });
        if (meld[id]) { meld[id].parentNode.scrollIntoView({block: 'center'}); if (felder[id]) felder[id].focus({preventScroll: true}); }
      }
      function weiter() {
        lesen();
        var x = kontaktFehler(teil.liste, z.antworten);
        if (x) { zeigen(x.id, x.text); return; }
        z.pos = teil.von + teil.liste.length - 1;
        weiterGehen();
      }
      unten(function () { lesen(); z.pos = teil.von; zurueckGehen(); }, weiter, t('weiter'));
      if (!erste) {
        window.scrollTo(0, oben);
        var ziel = stelle && (s.querySelector('[data-k="' + stelle + '"]') || s.querySelector('[data-k^="' + stelle + ':"]'));
        if (ziel) ziel.focus({preventScroll: true});
      } else if (meldung) zeigen(fehlerId, meldung);
    }

    function stoppKasten(art) {
      var k = el('div', 'stopp'), nr = art === '112' ? '112' : '116117';
      k.setAttribute('role', 'alert');
      k.appendChild(el('p', '', tablet ? t('st_tablet') : t('st_' + art)));
      if (!tablet) { var a = el('a', '', t('st_' + art + '_knopf')); a.href = 'tel:' + nr; k.appendChild(a); }
      return k;
    }
    /** Platz für den Hinweis hinter den Antworten; die Funktion zeigt den passenden zur Antwort w und liefert, ob einer dasteht. */
    function stoppPlatz(b, seite) {
      var p = el('div', 'stopp-platz'), da = '';
      if (b.stopp) seite.appendChild(p);
      return function (w, still) {
        var art = stoppArt(b, w);
        if (art !== da) {
          p.textContent = '';
          if (art) p.appendChild(stoppKasten(art));
          da = art;
          var leiste = main.querySelector('.unten'), tief = art && leiste ? p.getBoundingClientRect().bottom + 12 - leiste.getBoundingClientRect().top : 0;
          if (tief > 0 && !still) window.scrollBy({top: tief, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
        }
        return art !== '';
      };
    }

    /** Große Felder nebeneinander (am Handy ab sieben Stufen zweizeilig); die Texte der beiden Enden stehen darunter. gewaehlt(n) nach jedem Tipp. */
    function skalaFeld(b, bg, wert, platz, gewaehlt) {
      var smin = typeof b.min === 'number' ? b.min : 0, smax = typeof b.max === 'number' ? b.max : 5;
      var reihe = el('div', 'skala sk-' + (smax - smin + 1));
      reihe.setAttribute('role', 'group');
      reihe.setAttribute('aria-label', txt(bg, b, 'frage'));
      for (var sn = smin; sn <= smax; sn++) (function (n) {
        var ende = n === smin ? txt(bg, b, 'links') : (n === smax ? txt(bg, b, 'rechts') : ''), k = el('button', 'stufe', String(n));
        k.type = 'button';
        if (ende) k.setAttribute('aria-label', n + ': ' + ende);
        k.setAttribute('aria-pressed', String(wert === n));
        k.addEventListener('click', function () {
          reihe.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === k)); });
          gewaehlt(n);
        });
        reihe.appendChild(k);
      })(sn);
      platz.appendChild(reihe);
      if (txt(bg, b, 'links') || txt(bg, b, 'rechts')) {
        var enden = el('div', 'enden');
        [[smin, 'links'], [smax, 'rechts']].forEach(function (x) { enden.appendChild(el('span', '', txt(bg, b, x[1]) ? x[0] + ' = ' + txt(bg, b, x[1]) : '')); });
        enden.setAttribute('aria-hidden', 'true');
        platz.appendChild(enden);
      }
      return reihe;
    }
    function eingabeFeld(b) {
      var e = el(b.typ === 'textlang' ? 'textarea' : 'input', 'eingabe');
      if (b.typ === 'datum') e.type = 'date';
      if (b.typ === 'zahl') { e.inputMode = 'decimal'; e.autocomplete = 'off'; }
      if (b.typ === 'telefon') { e.type = 'tel'; e.autocomplete = 'tel'; e.maxLength = 30; }
      if (b.typ === 'email') { e.type = 'email'; e.autocomplete = 'email'; e.maxLength = 254; }
      if (b.typ === 'text') e.maxLength = 300;
      if (b.typ === 'textlang') { e.maxLength = 3000; e.rows = 5; }
      return e;
    }

    /**
     * Alle Fragen eines Abschnitts auf einer Seite. Nachfragen erscheinen unter ihrer Frage, sobald die Antwort passt; die Seite bleibt dabei stehen (nichts wird
     * neu gezeichnet). Fehlt etwas, steht der Hinweis an jeder betroffenen Frage. Aus der Übersicht geöffnet, führt „Weiter“ dorthin zurück.
     */
    function abschnittSeite(teil, meldung) {
      var bg = z.daten.bogen, start = folge(bg, z.antworten, z.offen)[z.pos].id, zurUebersicht = !!z.zeigen, ziel = meldung || z.zeigen || z.ziel ? start : '';
      z.ziel = '';
      melden(ziel || teil.liste.filter(function (b) { return b.typ !== 'info'; })[0].id);
      var liste = teil.liste.filter(function (b) { return !schonDa(b) || b.id === ziel; });      // steht schon auf der ersten Seite
      liste.forEach(function (b) { if (z.antworten[b.id] === undefined && vorgabe(b) !== undefined) z.antworten[b.id] = vorgabe(b); });
      leeren();
      stand(teil.von);
      var s = el('section', 'inhalt seite'), gitter = el('div', 's-gitter'), zeilen = {}, name = abschnitt(bg, teil.liste[0]);
      if (name) s.appendChild(el('h2', '', name));

      function lesenAlle() {
        liste.forEach(function (b) {
          if (!zeilen[b.id] || !zeilen[b.id].lesen) return;
          var w = zeilen[b.id].lesen();
          if (leer(b, w)) delete z.antworten[b.id]; else z.antworten[b.id] = w;
        });
      }
      function sichtbareZeilen() { var f = folge(bg, z.antworten, z.offen); return liste.filter(function (b) { return f.indexOf(b) >= 0; }); }
      function nachsehen() {
        lesenAlle();
        var da = sichtbareZeilen();
        liste.forEach(function (b) { zeilen[b.id].box.hidden = da.indexOf(b) < 0; });
        gitter.querySelectorAll('.s-gruppe').forEach(function (g) { g.hidden = !g.querySelector('.s-zeile:not([hidden])'); });
      }
      /** Nach einer Wahl: die nächste offene Frage ins Bild holen, falls sie darunter liegt. */
      function naechste(b) {
        nachsehen();
        var da = sichtbareZeilen(), n = da.slice(da.indexOf(b) + 1).filter(function (x) { return x.typ !== 'info' && leer(x, z.antworten[x.id]); })[0];
        if (!n) return;
        var r = zeilen[n.id].box.getBoundingClientRect(), tief = Math.min(r.bottom + 16 - fuss.getBoundingClientRect().top, r.top - 16);
        if (tief > 0) window.scrollBy({top: tief, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
      }
      /** Enter: ins nächste Feld der Seite, nach dem letzten weiter. */
      function feldWeiter(e) {
        var alle = [].filter.call(s.querySelectorAll('input,textarea'), function (x) { return x.offsetParent !== null; }), n = alle[alle.indexOf(e) + 1];
        if (n) n.focus(); else weiter();
      }
      function eingabe(b, e) {
        e.setAttribute('aria-labelledby', 's-' + b.id);
        if (b.typ !== 'textlang') {
          e.enterKeyHint = 'next';
          e.addEventListener('keydown', function (x) { if (x.key === 'Enter') { x.preventDefault(); feldWeiter(e); } });
        }
        return e;
      }
      function wahlFeld(b, reihe, zeile) {
        var mehr = b.typ === 'mehrfach', wert = z.antworten[b.id], gewaehlt = mehr ? (Array.isArray(wert) ? wert.slice() : []) : (wert === undefined ? [] : [wert]);
        var opt = b.typ === 'janein' ? [['ja', t('ja')], ['nein', t('nein')]] : (b.optionen || []).map(function (o, i) { return [i, optText(bg, b, i)]; });
        var eigen = gewaehlt.filter(function (x) { return typeof x === 'string' && b.typ !== 'janein'; })[0], g = el('div', 's-wahl' + (b.typ === 'janein' ? ' gleich' : '')), knoepfe = [], feld = null;
        gewaehlt = gewaehlt.filter(function (x) { return b.typ === 'janein' || typeof x === 'number'; });
        if (eigen !== undefined) gewaehlt.push('+');
        if (b.sonstiges && b.typ !== 'janein') opt.push(['+', t('sonstiges')]);
        g.setAttribute('role', 'group'); g.setAttribute('aria-labelledby', 's-' + b.id);
        function zeigen() {
          knoepfe.forEach(function (k, i) { k.setAttribute('aria-pressed', String(gewaehlt.indexOf(opt[i][0]) >= 0)); });
          if (feld) feld.hidden = gewaehlt.indexOf('+') < 0;
        }
        opt.forEach(function (o) {
          var k = el('button', 'option' + (mehr ? ' mehr' : ''));
          k.type = 'button';
          k.appendChild(el('span', '', o[1]));
          k.addEventListener('click', function () {
            var da = gewaehlt.indexOf(o[0]) >= 0;
            if (mehr) gewaehlt = mehrfachTipp(b, gewaehlt, o[0]);
            else gewaehlt = da && !b.pflicht ? [] : [o[0]];        // noch einmal angetippt: keine Angabe
            zeigen();
            zeile.meld.hidden = true;
            var halt = stopp(gewaehlt);
            if (o[0] === '+' && !feld.hidden) { nachsehen(); feld.focus(); } else if (mehr || halt || !gewaehlt.length) nachsehen(); else naechste(b);
          });
          knoepfe.push(k); g.appendChild(k);
        });
        reihe.appendChild(g);
        if (b.sonstiges && b.typ !== 'janein') {
          feld = eingabe({id: b.id, typ: 'text'}, el('input', 'eingabe'));
          feld.maxLength = 300; feld.setAttribute('aria-label', t('sonstiges')); feld.removeAttribute('aria-labelledby');
          if (eigen !== undefined) feld.value = eigen;
          reihe.appendChild(feld);
        }
        var stopp = stoppPlatz(b, reihe);
        stopp(gewaehlt, true);
        zeigen();
        zeile.ohneText = function () { return !!feld && gewaehlt.indexOf('+') >= 0 && feld.value.trim() === ''; };
        return function () {
          var aus = gewaehlt.filter(function (x) { return x !== '+'; });
          if (mehr) aus.sort(function (a, c) { return a - c; });
          if (gewaehlt.indexOf('+') >= 0 && feld.value.trim() !== '') aus.push(feld.value.trim());
          return mehr ? aus : aus[0];
        };
      }
      gruppieren(liste).forEach(function (gruppe) {
        var g = el('div', 's-gruppe'), erste = gruppe[0];
        if (['mehrfach', 'skala', 'info', 'textlang', 'rauchen', 'koerper'].indexOf(erste.typ) >= 0 || (erste.typ === 'auswahl' && (erste.optionen || []).length > 4)) g.classList.add('breit');
        gruppe.forEach(function (b) {
          var box = el('div', 's-zeile' + (b === erste ? '' : ' s-folge')), meld = el('p', 'fehler'), zeile = zeilen[b.id] = {box: box, meld: meld};
          var frageText = txt(bg, b, 'frage'), kopfzeile = el('p', 'k-frage', frageText), wert = z.antworten[b.id];
          kopfzeile.id = 's-' + b.id;
          box.setAttribute('data-id', b.id);
          meld.hidden = true; meld.setAttribute('role', 'alert');
          if (frageText) box.appendChild(kopfzeile);
          if (b.typ === 'info') box.appendChild(absaetze(txt(bg, b, 'text')));
          if (b.hilfe) box.appendChild(el('p', 'hinweis', txt(bg, b, 'hilfe')));
          if (FACH[b.typ]) {
            var fachwert = wert;
            var fach = FACH[b.typ].zeigen({b: b, bogen: bg, wert: wert, seite: box, still: true, setzen: function (w) { fachwert = w; }, weiter: function () { feldWeiter(document.activeElement); },
              weiterGehen: function () { naechste(b); }, knopfWeiter: function () { meld.hidden = true; }});
            zeile.lesen = function () { var w = fach(); return w === undefined ? (leer(b, fachwert || {}) ? undefined : fachwert) : w; };
          } else if (b.typ === 'skala') {
            var stufe = wert;
            skalaFeld(b, bg, wert, box, function (n) { stufe = n; meld.hidden = true; naechste(b); });
            zeile.lesen = function () { return stufe; };
          } else if (['janein', 'auswahl', 'mehrfach'].indexOf(b.typ) >= 0) zeile.lesen = wahlFeld(b, box, zeile);
          else if (b.typ !== 'info') {
            var e = eingabe(b, eingabeFeld(b));
            if (b.typ === 'textlang') e.rows = 2;
            e.value = wert === undefined ? '' : String(wert);
            if (b.einheit) { var mit = el('div', 's-einheit'); mit.appendChild(e); mit.appendChild(el('span', 'einheit', txt(bg, b, 'einheit'))); box.appendChild(mit); } else box.appendChild(e);
            zeile.lesen = function () { return e.value.trim(); };
          }
          box.appendChild(meld);
          if (VORSCHAU && b.typ !== 'info') box.addEventListener('focusin', function () { melden(b.id); });
          g.appendChild(box);
        });
        gitter.appendChild(g);
      });
      s.appendChild(gitter);
      s.addEventListener('input', function (x) {
        var box = x.target.closest('.s-zeile');
        if (box) zeilen[box.getAttribute('data-id')].meld.hidden = true;
        nachsehen();
      });
      main.appendChild(s);
      schloss();
      m.angaben = false;
      nachsehen();
      merkZeile();
      merkSchreiben();
      merkBeimTippen(s, lesenAlle);
      function zeigenBei(id) {
        zeilen[id].box.scrollIntoView({block: 'center'});
        var e = zeilen[id].box.querySelector('.s-zeile > .s-wahl button, input:not([hidden]), textarea, button');
        if (e && !VORSCHAU) e.focus({preventScroll: true});
      }
      function weiter() {
        lesenAlle();
        var da = sichtbareZeilen(), falsch = '';
        da.forEach(function (b) {
          var x = zeilen[b.id].ohneText && zeilen[b.id].ohneText() ? t('sonstiges_fehlt') : pruefen(b, z.antworten[b.id]);
          zeilen[b.id].meld.textContent = x; zeilen[b.id].meld.hidden = !x;
          if (x && !falsch) falsch = b.id;
        });
        if (falsch) { zeigenBei(falsch); return; }
        if (zurUebersicht) { uebersicht(); return; }
        z.pos = folge(bg, z.antworten, z.offen).indexOf(da[da.length - 1]);
        weiterGehen();
      }
      var fuss = unten(function () {
        lesenAlle();
        if (zurUebersicht) { uebersicht(); return; }
        z.pos = abschnittTeil(bg, z.antworten, z.offen, folge(bg, z.antworten, z.offen).indexOf(sichtbareZeilen()[0])).von;
        zurueckGehen();
      }, weiter, t('weiter'));
      if (ziel && zeilen[ziel] && !zeilen[ziel].box.hidden) {
        if (meldung) { zeilen[ziel].meld.textContent = meldung; zeilen[ziel].meld.hidden = false; }
        zeigenBei(ziel);
      }
    }

    /** Karte der Frage z.pos; meldung = Hinweis, warum sie noch einmal erscheint. */
    function frage(meldung) {
      bekanntPruefen();
      if (kontaktTeil(z.daten.bogen, z.antworten, z.offen, z.pos)) { z.jetzt = ''; kontaktSeite(meldung); return; }
      if (!z.jetzt && !meldung && zeileHier(z.pos)) { bekanntSeite(); return; }
      var teil = z.jetzt ? null : abschnittTeil(z.daten.bogen, z.antworten, z.offen, z.pos);
      if (teil) { abschnittSeite(teil, meldung); return; }
      z.ziel = '';
      var f = folge(z.daten.bogen, z.antworten, z.offen);
      if (z.pos >= f.length) { uebersicht(); return; }
      var b = f[z.pos];
      melden(b.id);
      var fragen = f.filter(function (x) { return x.typ !== 'info' && (x === b || !schonDa(x)); });
      var nr = fragen.indexOf(b) + 1;
      leeren();
      var bg = z.daten.bogen;
      stand(z.pos, b.typ === 'info' ? t('hinweis') : t('frage', {n: nr, m: fragen.length}), f.length ? z.pos / f.length : 0);
      var s = el('section', 'inhalt');
      var ab = abschnitt(bg, b);
      if (ab && ab !== txt(bg, b, 'frage')) s.appendChild(el('p', 'abschnitt', ab));
      if (b.frage) s.appendChild(el('h2', '', txt(bg, b, 'frage')));
      if (b.typ === 'info') s.appendChild(absaetze(txt(bg, b, 'text')));
      if (b.hilfe) s.appendChild(el('p', 'hinweis', txt(bg, b, 'hilfe')));
      var meld = el('p', 'fehler', meldung || '');
      meld.hidden = !meldung;
      // Mit „Ändern“ geöffnet: Der zweite Tipp eines Doppeltipps trifft sonst die Antwort, die an derselben Stelle erscheint.
      if (z.jetzt) {
        var geoeffnet = Date.now();
        s.addEventListener('click', function (e) { if (Date.now() - geoeffnet < 500) { e.stopPropagation(); e.preventDefault(); } }, true);
      }
      var vorherWert = z.antworten[b.id], vorherOffen = z.offen[b.id];
      // Ein Tipp auf eine Antwort geht nach kurzer Zeit weiter: je Karte nur einmal (Doppeltipp) und nur, solange sie noch zu sehen ist.
      var gegangen = false;
      var einmalWeiter = function () { if (gegangen || !s.isConnected) return; gegangen = true; weiterGehen(); };
      // Frage mit schon bekanntem Stand: ab der ersten eigenen Antwort (auch derselben) gilt sie als bewusst beantwortet, nicht nur als bestätigt.
      var bewusst = function () { if (istBekannt(b)) z.offen[b.id] = true; };
      var setzen = function (w) { if (w !== z.antworten[b.id]) bewusst(); if (leer(b, w)) delete z.antworten[b.id]; else z.antworten[b.id] = w; };
      // Vorbelegte Antwort der Praxis: gilt, solange der Patient nichts anderes gewählt hat.
      if (z.antworten[b.id] === undefined && vorgabe(b) !== undefined) setzen(vorgabe(b));
      var wert = z.antworten[b.id];
      var lesen = null;
      var sofort = false;
      var sonstLeer = null;   // „Sonstiges“ gewählt, aber nichts hineingeschrieben → Hinweis statt Weiter
      // „Sonstiges“: eigener Knopf am Ende der Antworten, darunter ein Textfeld, das nur bei dieser Wahl erscheint.
      var sonstFeld = null;
      var sonstKnopf = function (an, liste, mehr, umschalten) {
        var k = el('button', 'option' + (mehr ? ' mehr' : ''), t('sonstiges'));
        k.type = 'button';
        k.setAttribute('aria-pressed', String(an));
        sonstFeld = el('input', 'eingabe sonstiges');
        sonstFeld.maxLength = 300;
        sonstFeld.setAttribute('aria-label', t('sonstiges'));
        sonstFeld.hidden = !an;
        k.addEventListener('click', function () { umschalten(k); sonstFeld.hidden = k.getAttribute('aria-pressed') !== 'true'; if (!sonstFeld.hidden) sonstFeld.focus(); });
        sonstFeld.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); weiter(); } });
        liste.appendChild(k);
        liste.appendChild(sonstFeld);
        return k;
      };

      if (FACH[b.typ]) {
        sofort = b.typ === 'rauchen' || b.typ === 'dokumente';
        lesen = FACH[b.typ].zeigen({b: b, bogen: bg, wert: wert, seite: s,
          setzen: setzen, weiter: function () { weiter(); }, weiterGehen: einmalWeiter,
          knopfWeiter: function () { fuss.querySelector('.haupt').textContent = t('weiter'); meld.hidden = true; }});
      } else if (b.typ === 'skala') {
        sofort = true;
        skalaFeld(b, bg, wert, s, function (n) { setzen(n); setTimeout(einmalWeiter, 220); });
      } else if (b.typ === 'janein' || b.typ === 'auswahl') {
        sofort = true;
        var liste = el('div', 'wahl');
        var optionen = [];
        if (b.typ === 'janein') optionen = [{w: 'ja', t: t('ja')}, {w: 'nein', t: t('nein')}];
        else optionen = (b.optionen || []).map(function (o, i) { return {w: i, t: optText(bg, b, i)}; });
        var eigenAn = b.typ === 'auswahl' && b.sonstiges && typeof wert === 'string';
        optionen.forEach(function (o) {
          var k = el('button', 'option' + (b.typ === 'janein' ? ' halb' : ''));
          k.type = 'button';
          k.appendChild(el('span', '', o.t));
          k.setAttribute('aria-pressed', String(wert === o.w));
          k.addEventListener('click', function () {
            bewusst();
            setzen(o.w);
            eigenAn = false;
            if (sonstFeld) sonstFeld.hidden = true;
            liste.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
            k.setAttribute('aria-pressed', 'true');
            if (stopp(o.w)) { fuss.querySelector('.haupt').textContent = t('weiter'); return; }      // nicht von selbst weiter: Der Hinweis soll gelesen werden
            setTimeout(function () { if (!eigenAn && stoppArt(b, z.antworten[b.id]) === '') einmalWeiter(); }, 220);
          });
          liste.appendChild(k);
        });
        if (b.typ === 'auswahl' && b.sonstiges) {
          sonstKnopf(eigenAn, liste, false, function (k) {
            liste.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
            k.setAttribute('aria-pressed', 'true');
            eigenAn = true;
            stopp(undefined);
          });
          if (eigenAn) sonstFeld.value = wert;
          lesen = function () {
            if (!eigenAn) return z.antworten[b.id];
            var v = sonstFeld.value.trim();
            sonstLeer = v === '';
            return v === '' ? undefined : v;
          };
        }
        if (b.typ === 'janein') liste.classList.add('reihe');
        s.appendChild(liste);
        var stopp = stoppPlatz(b, s);
        stopp(eigenAn ? undefined : wert, true);
      } else if (b.typ === 'mehrfach') {
        var gewaehlt = Array.isArray(wert) ? wert.slice() : [];
        var ml = el('div', 'wahl'), mehrKnoepfe = [];
        (b.optionen || []).forEach(function (o, i) {
          var k = el('button', 'option mehr'), zeilig = optText(bg, b, i).split('\n');
          if (zeilig.length < 2) k.textContent = zeilig[0];
          else { var inhalt = el('span', '', zeilig[0]); inhalt.appendChild(el('small', '', zeilig.slice(1).join(' '))); k.appendChild(inhalt); }     // Name und Preis, darunter die Erklärung
          k.type = 'button';
          k.setAttribute('aria-pressed', String(gewaehlt.indexOf(i) >= 0));
          k.addEventListener('click', function () {
            gewaehlt = mehrfachTipp(b, gewaehlt, i).sort(function (a, c) { return a - c; });
            mehrKnoepfe.forEach(function (x, n) { x.setAttribute('aria-pressed', String(gewaehlt.indexOf(n) >= 0)); });
            if (mehrEigen && o.allein && gewaehlt.indexOf(i) >= 0) { mehrEigen.setAttribute('aria-pressed', 'false'); sonstFeld.hidden = true; }
            stopp(gewaehlt);
          });
          mehrKnoepfe.push(k);
          ml.appendChild(k);
        });
        var eigen = gewaehlt.filter(function (x) { return typeof x === 'string'; })[0];
        gewaehlt = gewaehlt.filter(function (x) { return typeof x === 'number'; });
        var mehrEigen = b.sonstiges ? sonstKnopf(eigen !== undefined, ml, true, function (k) {
          k.setAttribute('aria-pressed', String(k.getAttribute('aria-pressed') !== 'true'));
          gewaehlt = gewaehlt.filter(function (x) { return !b.optionen[x].allein; });
          mehrKnoepfe.forEach(function (x, n) { x.setAttribute('aria-pressed', String(gewaehlt.indexOf(n) >= 0)); });
        }) : null;
        if (mehrEigen && eigen !== undefined) sonstFeld.value = eigen;
        s.appendChild(ml);
        var stopp = stoppPlatz(b, s);
        stopp(gewaehlt, true);
        lesen = function () {
          var aus = gewaehlt.slice();
          if (mehrEigen && mehrEigen.getAttribute('aria-pressed') === 'true') {
            var v = sonstFeld.value.trim();
            sonstLeer = v === '';
            if (v !== '') aus.push(v);
          }
          return aus;
        };
      } else if (b.typ === 'unterschrift') {
        var feld = el('div', 'unterschrift');
        var c = el('canvas');
        feld.appendChild(c);
        feld.appendChild(el('span', 'linie', t('unterschrift')));
        s.appendChild(feld);
        var loeschen = knopf(t('neu_unterschreiben'), 'klein', function () { strich = false; verlauf = null; ctx.clearRect(0, 0, c.width, c.height); delete z.antworten[b.id]; delete z.stift[b.id]; });
        s.appendChild(loeschen);
        // Strichverlauf nur, wenn die Praxis ihn nicht abgeschaltet hat (Stiftdaten.php); er steht in ihrer Datenschutzinformation, nicht am Feld
        var verlauf = bg.stift === true && wert ? z.stift[b.id] || null : null;
        var merken = function (e, neu) {
          if (bg.stift !== true) return;
          if (!verlauf && wert && strich) return;      // Bild ohne seinen Verlauf (z. B. aus einem früheren Stand): keinen halben Verlauf anlegen
          verlauf = z.stift[b.id] = stiftPunkt(verlauf, c, e, neu);
        };
        var ctx = null;
        var strich = !!wert;
        var zeichnen = false;
        var vorher = null;
        var hoehe = 200;
        setTimeout(function () {
          var r = feld.getBoundingClientRect();
          var dpr = window.devicePixelRatio || 1;
          c.width = Math.round(r.width * dpr);
          hoehe = Math.round(c.getBoundingClientRect().height) || 200;
          c.height = Math.round(hoehe * dpr);
          c.style.height = hoehe + 'px';
          ctx = c.getContext('2d');
          ctx.scale(dpr, dpr);
          ctx.lineWidth = 2.4;
          ctx.lineCap = 'round';
          ctx.lineJoin = 'round';
          ctx.strokeStyle = '#10241f';
          if (wert) { var bild = new Image(); bild.onload = function () { ctx.drawImage(bild, 0, 0, r.width, hoehe); }; bild.src = wert; }
        }, 0);
        var punkt = function (e) { var r = c.getBoundingClientRect(); return {x: e.clientX - r.left, y: e.clientY - r.top}; };
        c.addEventListener('pointerdown', function (e) { if (!ctx) return; zeichnen = true; vorher = punkt(e); merken(e, true); c.setPointerCapture(e.pointerId); e.preventDefault(); });
        c.addEventListener('pointermove', function (e) {
          if (!zeichnen || !ctx) return;
          var p = punkt(e);
          ctx.beginPath(); ctx.moveTo(vorher.x, vorher.y); ctx.lineTo(p.x, p.y); ctx.stroke();
          if (bg.stift === true) stiftFein(e).forEach(function (x) { merken(x, false); });
          vorher = p; strich = true; e.preventDefault();
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (n) { c.addEventListener(n, function () { zeichnen = false; }); });
        lesen = function () {
          if (!strich || !ctx) return '';
          var aus = document.createElement('canvas');
          var faktor = Math.min(1, 600 / c.width);
          aus.width = Math.round(c.width * faktor);
          aus.height = Math.round(c.height * faktor);
          var a = aus.getContext('2d');
          a.fillStyle = '#fff';
          a.fillRect(0, 0, aus.width, aus.height);
          a.drawImage(c, 0, 0, aus.width, aus.height);
          return aus.toDataURL('image/png');
        };
      } else if (b.typ !== 'info') {
        var eingabe = eingabeFeld(b);
        eingabe.value = wert === undefined ? '' : String(wert);
        eingabe.setAttribute('aria-label', txt(bg, b, 'frage') || 'Antwort');
        s.appendChild(eingabe);
        if (b.einheit) s.appendChild(el('span', 'einheit', txt(bg, b, 'einheit')));
        lesen = function () { return eingabe.value.trim(); };
        setTimeout(function () { vonSelbst(eingabe); }, 0);
        if (b.typ !== 'textlang') eingabe.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); weiter(); } });
      }
      s.appendChild(meld);
      main.appendChild(s);
      schloss();
      m.angaben = false;
      merkZeile();
      merkSchreiben();
      if (lesen && !nieMerken(b)) merkBeimTippen(s, function () { if (!gegangen) setzen(lesen()); }); else m.jetzt = null;
      var weiter = function () {
        sonstLeer = null;
        if (lesen) setzen(lesen());
        if (!leer(b, z.antworten[b.id])) bewusst();
        if (sonstLeer) { meld.textContent = t('sonstiges_fehlt'); meld.hidden = false; sonstFeld.focus(); return; }
        var f2 = pruefen(b, z.antworten[b.id]);
        if (f2) { meld.textContent = f2; meld.hidden = false; return; }
        weiterGehen();
      };
      var zurueck = function () {
        sonstLeer = null;
        var w = lesen ? lesen() : z.antworten[b.id];
        if (sonstLeer && istBekannt(b)) {      // leeres „Sonstiges“ ist keine Antwort: Der Stand von vorher bleibt
          if (vorherWert === undefined) delete z.antworten[b.id]; else z.antworten[b.id] = vorherWert;
          if (vorherOffen) z.offen[b.id] = true; else delete z.offen[b.id];
        } else if (lesen) setzen(w);
        zurueckGehen();
      };
      var fuss = unten(zurueck, weiter, sofort && !b.pflicht && leer(b, wert) ? t('ueberspringen') : t('weiter'));
    }

    function uebersicht() {
      z.jetzt = z.zeigen = '';
      bekanntPruefen();
      var f = folge(z.daten.bogen, z.antworten, z.offen), nurBestaetigt = bestaetigte(z.daten.bogen, z.antworten, z.offen);
      z.pos = f.length;
      leeren();
      kopf(titel(), t('fast'), 1);
      var s = el('section', 'inhalt');
      var halt = stoppGesamt(z.daten.bogen, z.antworten, z.offen);
      if (halt) s.appendChild(stoppKasten(halt));
      s.appendChild(el('h2', '', t('pruefen')));
      var dl = el('ol', 'pruef');
      if (fest) {
        var person = el('li'), pk = el('button', 'zeile');
        pk.type = 'button';
        pk.appendChild(el('span', 'f', t('s_angaben')));
        pk.appendChild(el('span', 'a', z.stamm.vorname + ' ' + z.stamm.nachname + ', ' + antwortText({typ: 'datum'}, z.stamm.geburtsdatum)));
        pk.addEventListener('click', function () { stammSeite(true); });
        person.appendChild(pk);
        dl.appendChild(person);
      }
      var letzter = '';
      f.forEach(function (b, i) {
        if (b.typ === 'info') return;
        var ab = abschnitt(z.daten.bogen, b);
        if (ab && ab !== letzter) { var ueber = el('li', 'teil-kopf'); ueber.appendChild(el('h3', 'abschnitt', ab)); dl.appendChild(ueber); }
        letzter = ab;
        var li = el('li');
        var k = el('button', 'zeile');
        k.type = 'button';
        k.appendChild(el('span', 'f', txt(z.daten.bogen, b, 'frage')));
        k.appendChild(el('span', 'a', antwortText(b, z.antworten[b.id], z.daten.bogen) + (nurBestaetigt.indexOf(b.id) >= 0 ? ' (' + t('b_bestaetigt') + ')' : '')));
        k.addEventListener('click', function () { if (zeileHier(i) && b.seite !== 'kontakt') { aendern(b, i); return; } z.pos = i; z.zeigen = b.id; frage(); });
        li.appendChild(k);
        dl.appendChild(li);
      });
      s.appendChild(dl);
      var status = el('p', 'status');
      status.setAttribute('role', 'status');
      s.appendChild(status);
      main.appendChild(s);
      schloss();
      merkZeile();
      merkSchreiben();
      var u = unten(function () { z.pos = f.length - 1; frage(); }, async function () {
        // Fehlt noch etwas, nie absenden: Die Praxis müsste den ganzen Bogen verwerfen.
        var offen = ersterFehler(z.daten.bogen, z.antworten, z.offen);
        if (offen) { z.pos = offen.pos; z.zeigen = f[offen.pos] ? f[offen.pos].id : ''; frage(offen.text); return; }
        if (VORSCHAU) { status.textContent = 'Das ist nur die Vorschau: Hier wird nichts gesendet.'; return; }
        var k = u.querySelector('.haupt');
        k.disabled = true;
        status.textContent = t('sendet');
        try {
          var zahl = await z.aufgabe;
          var doks = f.filter(function (b) { return b.typ === 'dokumente' && !leer(b, z.antworten[b.id]); }).map(function (b) { return z.antworten[b.id]; });
          if (doks.length) {
            await dokHochladen(doks, adresse, id, z.daten.ticket, function (p) { status.textContent = t('f_d_hoch', {p: p}); if (tablet) z.wecken(); });
            status.textContent = t('sendet');
          }
          var inhalt = {v: 1, id: id, geburtsdatum: z.geb, sprache: SP, antworten: auswahl(z.daten.bogen, z.antworten, z.offen), gesendet: new Date().toISOString()};
          var nur = bestaetigte(z.daten.bogen, z.antworten, z.offen);
          if (nur.length) inhalt.bestaetigt = nur;
          stiftDazu(inhalt, z.stift);
          if (fest) { inhalt.stamm = z.stamm; inhalt.stand = z.daten.stand; }
          var paket = await verschluesseln(inhalt, z.daten.schluessel, id);
          var r = await fetch(adresse + '/senden', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ticket: z.daten.ticket, zahl: zahl, webseite: '', paket: paket})});
          var j = await r.json().catch(function () { return {}; });
          if (!r.ok || !j.ok) throw new Error(j.fehler || t('fehlgeschlagen'));
          z.fertig = true;
          z.stift = {};
          merkVergessen();
          fertig();
        } catch (e) {
          status.textContent = e.message || t('fehlgeschlagen');
          k.disabled = false;
        }
      }, t('absenden'));
    }

    function fertig() {
      leeren();
      kopf(titel(), t('gesendet'), 1);
      var s = el('section', 'inhalt fertig');
      s.appendChild(el('h2', '', t('danke')));
      s.appendChild(el('p', 'text', tablet ? 'Ihre Angaben sind verschlüsselt bei der Praxis angekommen. Bitte legen Sie das Tablet zurück.' : t('danke_text')));
      var halt = stoppGesamt(z.daten.bogen, z.antworten, z.offen);
      if (halt) s.insertBefore(stoppKasten(halt), s.firstChild);
      z.halt = halt !== '';
      // Anonyme Bewertung anbieten: eigene Seite ohne Kennung; der Abdruck des Schlüssels steht wie im Aushang hinter „#“. Nichts vom Bogen geht mit.
      var bw = z.daten.bogen && z.daten.bogen.bewertung;
      if (bw && tablet && tablet.bewertung) bw = tablet.bewertung;      // das Tablet kennt den Abdruck schon von der Praxis
      z.angebot = typeof bw === 'string' && /^[A-Za-z0-9_-]{22}$/.test(bw);
      if (z.angebot) {
        var a = el('div', 'bw-angebot');
        a.appendChild(el('h3', '', t('bw_frage')));
        a.appendChild(el('p', '', t('bw_text')));
        var k = el('button', 'bw-los', t('bw_knopf'));
        k.type = 'button';
        k.addEventListener('click', function () { location.replace(basis + '/b#' + bw); });
        a.appendChild(k);
        s.appendChild(a);
      }
      main.appendChild(s);
      if (tablet) { unten(null, function () { tabletZurueck(tablet); }, 'Fertig'); z.wecken(); }
    }

    if (VORSCHAU) { vorschau(); return; }
    window.addEventListener('beforeunload', function (e) { if (!tablet && (z.pos >= 0 || z.getippt) && !z.fertig && (!m.da || m.offen)) { e.preventDefault(); e.returnValue = ''; } });
    if (!krypto || !krypto.subtle) { fehler('Ihr Browser kann die Angaben nicht verschlüsseln. Bitte öffnen Sie den Link in einem aktuellen Browser.'); return; }
    if (!/^[A-Za-z0-9_-]{22}$/.test(abdruckSoll)) { fehler('Dieser Link ist unvollständig. Bitte öffnen Sie ihn genau so, wie Sie ihn von der Praxis bekommen haben (z. B. den QR-Code erneut scannen).'); return; }
    laden('').catch(function () { fehler('Der Fragebogen ist gerade nicht erreichbar. Bitte später erneut versuchen.'); });
  }

  /**
   * Schriftgröße in drei Stufen (0 = normal, 1 = groß, 2 = sehr groß) als Klasse am <html>-Element; alle Maße der Seite hängen an rem.
   * Am eigenen Gerät merkt sie der Browser (localStorage), am Tablet der Praxis gilt sie nur bis zur Rückkehr zum Ruhebild.
   */
  var SCHRIFT = 'ph-schrift';
  function schriftStufe(w) { var n = parseInt(w, 10); return n === 1 || n === 2 ? n : 0; }
  function schriftLesen(tablet) {
    try { return schriftStufe((tablet ? window.sessionStorage : window.localStorage).getItem(SCHRIFT)); } catch (e) { return 0; }
  }
  function schriftSetzen(stufe) {
    var h = document.documentElement;
    h.classList.remove('gr-1', 'gr-2');
    if (stufe) h.classList.add('gr-' + stufe);
  }
  function schriftWahl(tablet) {
    var w = el('div', 'schrift');
    w.setAttribute('role', 'group');
    w.setAttribute('aria-label', 'Schriftgröße');
    var jetzt = schriftLesen(tablet);
    ['Normale Schrift', 'Große Schrift', 'Sehr große Schrift'].forEach(function (name, i) {
      var k = el('button', 'gr' + i, 'A');
      k.type = 'button';
      k.title = name;
      k.setAttribute('aria-label', name);
      k.setAttribute('aria-pressed', i === jetzt ? 'true' : 'false');
      k.addEventListener('click', function () {
        try { (tablet ? window.sessionStorage : window.localStorage).setItem(SCHRIFT, String(i)); } catch (e) { /* gesperrt: gilt dann nur für diese Seite */ }
        schriftSetzen(i);
        w.querySelectorAll('button').forEach(function (x, n) { x.setAttribute('aria-pressed', n === i ? 'true' : 'false'); });
      });
      w.appendChild(k);
    });
    return w;
  }

  /** Vom Tablet der Praxis geöffnet? Liefert {zurueck, geb, tablet} oder null. Die Rückkehr geht nur zur Tablet-Seite desselben Briefkastens. */
  function tabletLesen() {
    try {
      var d = JSON.parse(window.sessionStorage.getItem('ph-tablet') || 'null');
      if (!d || typeof d.zurueck !== 'string') return null;
      var u = new URL(d.zurueck, location.href);
      return u.origin === location.origin && /\/t\/[A-Za-z0-9_-]{22}$/.test(u.pathname) ? d : null;
    } catch (e) { return null; }
  }
  function tabletZurueck(d) {
    try { window.sessionStorage.removeItem('ph-tablet'); window.sessionStorage.removeItem(SCHRIFT); } catch (e) { /* gesperrt */ }
    location.replace(d.zurueck);
  }

  if (typeof window !== 'undefined') window.PraxisherzFormular = {stiftDazu: stiftDazu, stiftPunkt: stiftPunkt, stiftFein: stiftFein, verschluesseln: verschluesseln, umschlagKopf: umschlagKopf, gebSchluessel: gebSchluessel, umschlagOeffnen: umschlagOeffnen, abdruck: abdruck, rechnen: rechnen, b64: b64, vonB64: vonB64, tabletLesen: tabletLesen, tabletZurueck: tabletZurueck, schriftLesen: schriftLesen, schriftSetzen: schriftSetzen, schriftWahl: schriftWahl};
  if (typeof module === 'object' && module.exports) {
    module.exports = {stiftDazu: stiftDazu, stiftPunkt: stiftPunkt, gebLesen: gebLesen, auffuellen: auffuellen, STUFEN: STUFEN, umschlagKopf: umschlagKopf, gebSchluessel: gebSchluessel, umschlagOeffnen: umschlagOeffnen, merkFalsch: merkFalsch, t: t, stoppArt: stoppArt, stoppGesamt: stoppGesamt, mehrfachTipp: mehrfachTipp, vorgabe: vorgabe, anredeSetzen: anredeSetzen, WOERTER: WOERTER, DUWOERTER: DUWOERTER, abschnittTeil: abschnittTeil, gruppieren: gruppieren, schritte: schritte, fuerPatient: fuerPatient, alterAm: alterAm, merkSchluessel: merkSchluessel, merkPacken: merkPacken, merkOeffnen: merkOeffnen, merkBis: merkBis, merkAntworten: merkAntworten, merkStelle: merkStelle, verschluesseln: verschluesseln, abdruck: abdruck, rechnen: rechnen, nullBits: nullBits, sichtbar: sichtbar, folge: folge, pruefen: pruefen, ersterFehler: ersterFehler, auswahl: auswahl, istBekannt: istBekannt, alsZeile: alsZeile, kontaktTeil: kontaktTeil, einverstanden: einverstanden, kontaktFehler: kontaktFehler, bestaetigte: bestaetigte, antwortText: antwortText, sprachSetzen: sprachSetzen, txt: txt, t: t, WOERTER: WOERTER, schriftStufe: schriftStufe, SPRACHEN: SPRACHEN, GRENZEN: GRENZEN, ZEICHNEN: ZEICHNEN, ausduennen: ausduennen, DOK: DOK, dokArt: dokArt, dokTeile: dokTeile, dokLaenge: dokLaenge, dokVerschluesseln: dokVerschluesseln, dokHochladen: dokHochladen, b64: b64};
  }
  /** Am Tablet der Praxis keine Links aus der Seite heraus: Fußzeile zeigt nur den Hinweis auf die Anmeldung. */
  function fussTablet() {
    var f = document.querySelector('footer.rechtliches[data-tablet-text]');
    if (f && tabletLesen()) f.textContent = f.getAttribute('data-tablet-text');
  }
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', fussTablet); document.addEventListener('DOMContentLoaded', start); } else { fussTablet(); start(); }
  }
})();
