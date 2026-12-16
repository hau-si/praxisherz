/*
 * Praxisherz-Briefkasten: Fragebogen für Patienten, eine Frage je Bildschirm.
 * Sicherheit: Der Schlüsselabdruck steht im Link hinter „#“ (erreicht nie einen Server). Der öffentliche Schlüssel der Einladung muss
 * dazu passen, sonst wird nichts angezeigt. Die Antworten werden hier im Browser verschlüsselt (Web Crypto: ECDH P-256 mit einem
 * Schlüssel nur für diese Sendung, HKDF-SHA-256, AES-256-GCM, Zusatzdaten = Kennung der Einladung; neue Einladungen hybrid mit
 * X25519 + ML-KEM-768, siehe verschluesseln2). Der Briefkasten sieht nur Geheimtext.
 * Alle Texte werden als Text eingefügt (nie als HTML). Kein Cookie, kein Speicher im Browser, keine fremden Dienste.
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
  async function verschluesseln2(daten, schluessel, id) {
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
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(INFO2 + '|' + id)}, aes, kodierer.encode(JSON.stringify(daten)));
    ikm.fill(0); xGeheim.fill(0); paar.sk.fill(0);
    return {v: 2, epk: b64(paar.pk), kem: b64(k.cipherText), iv: b64(iv), ct: b64(ct)};
  }

  /** Antworten verschlüsseln: Fassung 2 bei einem Schlüssel „PHQ1…“, sonst Fassung 1 {v:1, epk, iv, ct} (ct mit 16 Byte GCM-Etikett am Ende). */
  async function verschluesseln(daten, spkiB64, id) {
    var roh = vonB64(spkiB64);
    if (roh.length === 1220 && roh[0] === 0x50 && roh[1] === 0x48 && roh[2] === 0x51 && roh[3] === 0x31) return verschluesseln2(daten, roh, id);
    var s = krypto.subtle;
    var praxis = await s.importKey('spki', vonB64(spkiB64), {name: 'ECDH', namedCurve: 'P-256'}, false, []);
    var eigen = await s.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
    var bits = await s.deriveBits({name: 'ECDH', public: praxis}, eigen.privateKey, 256);
    var epk = new Uint8Array(await s.exportKey('raw', eigen.publicKey));
    var hk = await s.importKey('raw', bits, 'HKDF', false, ['deriveKey']);
    var aes = await s.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: epk, info: kodierer.encode(INFO)}, hk, {name: 'AES-GCM', length: 256}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(INFO + '|' + id)}, aes, kodierer.encode(JSON.stringify(daten)));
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
      sendet: 'Wird verschlüsselt und gesendet …', gesendet: 'Gesendet', danke: 'Vielen Dank!', danke_text: 'Ihre Angaben sind verschlüsselt bei Ihrer Praxis angekommen. Sie können dieses Fenster jetzt schließen.',
      unterschrift: 'Unterschrift', neu_unterschreiben: 'Neu unterschreiben', unterschrieben: 'unterschrieben', pflicht: 'Bitte beantworten Sie diese Frage.', zahl: 'Bitte eine Zahl eingeben.',
      klein: 'Die Zahl ist zu klein (mindestens {n}).', gross: 'Die Zahl ist zu groß (höchstens {n}).', datum: 'Bitte ein Datum wählen.', lang: 'Der Text ist zu lang.',
      telefon: 'Bitte eine Telefonnummer eingeben (nur Ziffern, +, Leerzeichen).', email: 'Bitte eine gültige E-Mail-Adresse eingeben.', einleitung: 'Bitte beantworten Sie die folgenden Fragen. Sie können jederzeit zurückgehen.',
      fehlgeschlagen: 'Senden fehlgeschlagen. Bitte erneut versuchen.', sprache: 'Sprache', sonstiges: 'Sonstiges', sonstiges_fehlt: 'Bitte schreiben Sie kurz, was zutrifft.'},
    en: {weiter: 'Next', zurueck: 'Back', beginnen: 'Start', ueberspringen: 'Skip', absenden: 'Send encrypted', ja: 'Yes', nein: 'No',
      geb: 'For your security: your date of birth', geb_fehlt: 'Please enter your date of birth.', schloss: 'Your answers are encrypted on this device. Only your practice can read them.',
      frage: 'Question {n} of {m}', hinweis: 'Note', fragen: '{n} questions', bis_zu: 'Up to {n} questions', gueltig: 'valid until {d}', pruefen: 'Please check your answers', fast: 'Almost done',
      sendet: 'Encrypting and sending …', gesendet: 'Sent', danke: 'Thank you!', danke_text: 'Your answers have reached your practice in encrypted form. You can close this window now.',
      unterschrift: 'Signature', neu_unterschreiben: 'Sign again', unterschrieben: 'signed', pflicht: 'Please answer this question.', zahl: 'Please enter a number.',
      klein: 'The number is too small (at least {n}).', gross: 'The number is too large (at most {n}).', datum: 'Please choose a date.', lang: 'The text is too long.',
      telefon: 'Please enter a phone number (digits, +, spaces).', email: 'Please enter a valid e-mail address.', einleitung: 'Please answer the following questions. You can go back at any time.',
      fehlgeschlagen: 'Sending failed. Please try again.', sprache: 'Language', sonstiges: 'Other', sonstiges_fehlt: 'Please write briefly what applies.'},
    tr: {weiter: 'İleri', zurueck: 'Geri', beginnen: 'Başla', ueberspringen: 'Atla', absenden: 'Şifreli gönder', ja: 'Evet', nein: 'Hayır',
      geb: 'Güvenliğiniz için: doğum tarihiniz', geb_fehlt: 'Lütfen doğum tarihinizi girin.', schloss: 'Bilgileriniz bu cihazda şifrelenir. Yalnızca muayenehaneniz okuyabilir.',
      frage: 'Soru {n} / {m}', hinweis: 'Bilgi', fragen: '{n} soru', bis_zu: 'En fazla {n} soru', gueltig: '{d} tarihine kadar geçerli', pruefen: 'Lütfen bilgilerinizi kontrol edin', fast: 'Neredeyse bitti',
      sendet: 'Şifreleniyor ve gönderiliyor …', gesendet: 'Gönderildi', danke: 'Teşekkür ederiz!', danke_text: 'Bilgileriniz şifreli olarak muayenehanenize ulaştı. Bu pencereyi şimdi kapatabilirsiniz.',
      unterschrift: 'İmza', neu_unterschreiben: 'Yeniden imzala', unterschrieben: 'imzalandı', pflicht: 'Lütfen bu soruyu yanıtlayın.', zahl: 'Lütfen bir sayı girin.',
      klein: 'Sayı çok küçük (en az {n}).', gross: 'Sayı çok büyük (en fazla {n}).', datum: 'Lütfen bir tarih seçin.', lang: 'Metin çok uzun.',
      telefon: 'Lütfen bir telefon numarası girin.', email: 'Lütfen geçerli bir e-posta adresi girin.', einleitung: 'Lütfen aşağıdaki soruları yanıtlayın. İstediğiniz zaman geri dönebilirsiniz.',
      fehlgeschlagen: 'Gönderilemedi. Lütfen tekrar deneyin.', sprache: 'Dil', sonstiges: 'Diğer', sonstiges_fehlt: 'Lütfen neyin geçerli olduğunu kısaca yazın.'},
    ar: {weiter: 'التالي', zurueck: 'رجوع', beginnen: 'ابدأ', ueberspringen: 'تخطي', absenden: 'إرسال مشفّر', ja: 'نعم', nein: 'لا',
      geb: 'للأمان: تاريخ ميلادك', geb_fehlt: 'يرجى إدخال تاريخ ميلادك.', schloss: 'يتم تشفير بياناتك على هذا الجهاز. لا تستطيع قراءتها إلا عيادتك.',
      frage: 'السؤال {n} من {m}', hinweis: 'ملاحظة', fragen: '{n} أسئلة', bis_zu: 'حتى {n} أسئلة', gueltig: 'صالح حتى {d}', pruefen: 'يرجى التحقق من بياناتك', fast: 'اقتربت من النهاية',
      sendet: 'جارٍ التشفير والإرسال …', gesendet: 'تم الإرسال', danke: 'شكرًا جزيلًا!', danke_text: 'وصلت بياناتك مشفّرة إلى عيادتك. يمكنك إغلاق هذه النافذة الآن.',
      unterschrift: 'التوقيع', neu_unterschreiben: 'التوقيع من جديد', unterschrieben: 'تم التوقيع', pflicht: 'يرجى الإجابة على هذا السؤال.', zahl: 'يرجى إدخال رقم.',
      klein: 'الرقم صغير جدًا (على الأقل {n}).', gross: 'الرقم كبير جدًا (على الأكثر {n}).', datum: 'يرجى اختيار تاريخ.', lang: 'النص طويل جدًا.',
      telefon: 'يرجى إدخال رقم هاتف.', email: 'يرجى إدخال عنوان بريد إلكتروني صالح.', einleitung: 'يرجى الإجابة على الأسئلة التالية. يمكنك الرجوع في أي وقت.',
      fehlgeschlagen: 'فشل الإرسال. يرجى المحاولة مرة أخرى.', sprache: 'اللغة', sonstiges: 'أخرى', sonstiges_fehlt: 'يرجى كتابة ما ينطبق باختصار.'},
    ru: {weiter: 'Далее', zurueck: 'Назад', beginnen: 'Начать', ueberspringen: 'Пропустить', absenden: 'Отправить зашифрованно', ja: 'Да', nein: 'Нет',
      geb: 'Для безопасности: ваша дата рождения', geb_fehlt: 'Пожалуйста, введите дату рождения.', schloss: 'Ваши данные шифруются на этом устройстве. Прочитать их может только ваша практика.',
      frage: 'Вопрос {n} из {m}', hinweis: 'Примечание', fragen: 'Вопросов: {n}', bis_zu: 'До {n} вопросов', gueltig: 'действительно до {d}', pruefen: 'Пожалуйста, проверьте свои ответы', fast: 'Почти готово',
      sendet: 'Шифрование и отправка …', gesendet: 'Отправлено', danke: 'Спасибо!', danke_text: 'Ваши ответы в зашифрованном виде поступили в вашу практику. Теперь окно можно закрыть.',
      unterschrift: 'Подпись', neu_unterschreiben: 'Подписать заново', unterschrieben: 'подписано', pflicht: 'Пожалуйста, ответьте на этот вопрос.', zahl: 'Пожалуйста, введите число.',
      klein: 'Число слишком маленькое (не менее {n}).', gross: 'Число слишком большое (не более {n}).', datum: 'Пожалуйста, выберите дату.', lang: 'Текст слишком длинный.',
      telefon: 'Пожалуйста, введите номер телефона.', email: 'Пожалуйста, введите действительный адрес эл. почты.', einleitung: 'Пожалуйста, ответьте на следующие вопросы. Вы можете вернуться назад в любой момент.',
      fehlgeschlagen: 'Не удалось отправить. Пожалуйста, попробуйте ещё раз.', sprache: 'Язык', sonstiges: 'Другое', sonstiges_fehlt: 'Пожалуйста, кратко напишите, что подходит.'},
    uk: {weiter: 'Далі', zurueck: 'Назад', beginnen: 'Почати', ueberspringen: 'Пропустити', absenden: 'Надіслати зашифровано', ja: 'Так', nein: 'Ні',
      geb: 'Для безпеки: ваша дата народження', geb_fehlt: 'Будь ласка, введіть дату народження.', schloss: 'Ваші дані шифруються на цьому пристрої. Прочитати їх може лише ваша практика.',
      frage: 'Питання {n} з {m}', hinweis: 'Примітка', fragen: 'Питань: {n}', bis_zu: 'До {n} питань', gueltig: 'дійсно до {d}', pruefen: 'Будь ласка, перевірте свої відповіді', fast: 'Майже готово',
      sendet: 'Шифрування та надсилання …', gesendet: 'Надіслано', danke: 'Дякуємо!', danke_text: 'Ваші відповіді у зашифрованому вигляді надійшли до вашої практики. Тепер вікно можна закрити.',
      unterschrift: 'Підпис', neu_unterschreiben: 'Підписати знову', unterschrieben: 'підписано', pflicht: 'Будь ласка, дайте відповідь на це питання.', zahl: 'Будь ласка, введіть число.',
      klein: 'Число замале (щонайменше {n}).', gross: 'Число завелике (щонайбільше {n}).', datum: 'Будь ласка, виберіть дату.', lang: 'Текст задовгий.',
      telefon: 'Будь ласка, введіть номер телефону.', email: 'Будь ласка, введіть дійсну адресу ел. пошти.', einleitung: 'Будь ласка, дайте відповіді на наступні питання. Ви можете повернутися назад будь-коли.',
      fehlgeschlagen: 'Не вдалося надіслати. Спробуйте ще раз.', sprache: 'Мова', sonstiges: 'Інше', sonstiges_fehlt: 'Будь ласка, коротко напишіть, що підходить.'},
    pl: {weiter: 'Dalej', zurueck: 'Wstecz', beginnen: 'Rozpocznij', ueberspringen: 'Pomiń', absenden: 'Wyślij zaszyfrowane', ja: 'Tak', nein: 'Nie',
      geb: 'Dla bezpieczeństwa: Twoja data urodzenia', geb_fehlt: 'Proszę podać datę urodzenia.', schloss: 'Twoje dane są szyfrowane na tym urządzeniu. Tylko Twoja przychodnia może je odczytać.',
      frage: 'Pytanie {n} z {m}', hinweis: 'Wskazówka', fragen: 'Pytań: {n}', bis_zu: 'Do {n} pytań', gueltig: 'ważne do {d}', pruefen: 'Proszę sprawdzić swoje odpowiedzi', fast: 'Prawie gotowe',
      sendet: 'Szyfrowanie i wysyłanie …', gesendet: 'Wysłano', danke: 'Dziękujemy!', danke_text: 'Twoje odpowiedzi dotarły zaszyfrowane do przychodni. Możesz teraz zamknąć to okno.',
      unterschrift: 'Podpis', neu_unterschreiben: 'Podpisz ponownie', unterschrieben: 'podpisano', pflicht: 'Proszę odpowiedzieć na to pytanie.', zahl: 'Proszę podać liczbę.',
      klein: 'Liczba jest za mała (co najmniej {n}).', gross: 'Liczba jest za duża (najwyżej {n}).', datum: 'Proszę wybrać datę.', lang: 'Tekst jest za długi.',
      telefon: 'Proszę podać numer telefonu.', email: 'Proszę podać prawidłowy adres e-mail.', einleitung: 'Proszę odpowiedzieć na poniższe pytania. W każdej chwili możesz wrócić.',
      fehlgeschlagen: 'Wysyłanie nie powiodło się. Spróbuj ponownie.', sprache: 'Język', sonstiges: 'Inne', sonstiges_fehlt: 'Proszę krótko napisać, co dotyczy.'},
    ro: {weiter: 'Înainte', zurueck: 'Înapoi', beginnen: 'Începe', ueberspringen: 'Sari peste', absenden: 'Trimite criptat', ja: 'Da', nein: 'Nu',
      geb: 'Pentru siguranță: data nașterii', geb_fehlt: 'Vă rugăm să introduceți data nașterii.', schloss: 'Datele dvs. sunt criptate pe acest dispozitiv. Doar cabinetul dvs. le poate citi.',
      frage: 'Întrebarea {n} din {m}', hinweis: 'Notă', fragen: '{n} întrebări', bis_zu: 'Până la {n} întrebări', gueltig: 'valabil până la {d}', pruefen: 'Vă rugăm să verificați răspunsurile', fast: 'Aproape gata',
      sendet: 'Se criptează și se trimite …', gesendet: 'Trimis', danke: 'Vă mulțumim!', danke_text: 'Răspunsurile dvs. au ajuns criptate la cabinet. Acum puteți închide această fereastră.',
      unterschrift: 'Semnătură', neu_unterschreiben: 'Semnați din nou', unterschrieben: 'semnat', pflicht: 'Vă rugăm să răspundeți la această întrebare.', zahl: 'Vă rugăm să introduceți un număr.',
      klein: 'Numărul este prea mic (cel puțin {n}).', gross: 'Numărul este prea mare (cel mult {n}).', datum: 'Vă rugăm să alegeți o dată.', lang: 'Textul este prea lung.',
      telefon: 'Vă rugăm să introduceți un număr de telefon.', email: 'Vă rugăm să introduceți o adresă de e-mail validă.', einleitung: 'Vă rugăm să răspundeți la următoarele întrebări. Puteți reveni oricând.',
      fehlgeschlagen: 'Trimiterea a eșuat. Încercați din nou.', sprache: 'Limba', sonstiges: 'Altele', sonstiges_fehlt: 'Vă rugăm să scrieți pe scurt ce se aplică.'},
    fr: {weiter: 'Suivant', zurueck: 'Retour', beginnen: 'Commencer', ueberspringen: 'Passer', absenden: 'Envoyer chiffré', ja: 'Oui', nein: 'Non',
      geb: 'Pour votre sécurité : votre date de naissance', geb_fehlt: 'Veuillez saisir votre date de naissance.', schloss: 'Vos réponses sont chiffrées sur cet appareil. Seul votre cabinet peut les lire.',
      frage: 'Question {n} sur {m}', hinweis: 'Remarque', fragen: '{n} questions', bis_zu: 'Jusqu’à {n} questions', gueltig: 'valable jusqu’au {d}', pruefen: 'Veuillez vérifier vos réponses', fast: 'Presque terminé',
      sendet: 'Chiffrement et envoi …', gesendet: 'Envoyé', danke: 'Merci !', danke_text: 'Vos réponses sont arrivées chiffrées à votre cabinet. Vous pouvez fermer cette fenêtre.',
      unterschrift: 'Signature', neu_unterschreiben: 'Signer à nouveau', unterschrieben: 'signé', pflicht: 'Veuillez répondre à cette question.', zahl: 'Veuillez saisir un nombre.',
      klein: 'Le nombre est trop petit (au moins {n}).', gross: 'Le nombre est trop grand (au plus {n}).', datum: 'Veuillez choisir une date.', lang: 'Le texte est trop long.',
      telefon: 'Veuillez saisir un numéro de téléphone.', email: 'Veuillez saisir une adresse e-mail valide.', einleitung: 'Veuillez répondre aux questions suivantes. Vous pouvez revenir en arrière à tout moment.',
      fehlgeschlagen: 'L’envoi a échoué. Veuillez réessayer.', sprache: 'Langue', sonstiges: 'Autre', sonstiges_fehlt: 'Veuillez indiquer brièvement ce qui s’applique.'},
    it: {weiter: 'Avanti', zurueck: 'Indietro', beginnen: 'Inizia', ueberspringen: 'Salta', absenden: 'Invia cifrato', ja: 'Sì', nein: 'No',
      geb: 'Per sicurezza: la sua data di nascita', geb_fehlt: 'Inserisca la sua data di nascita.', schloss: 'I suoi dati vengono cifrati su questo dispositivo. Solo il suo studio può leggerli.',
      frage: 'Domanda {n} di {m}', hinweis: 'Nota', fragen: '{n} domande', bis_zu: 'Fino a {n} domande', gueltig: 'valido fino al {d}', pruefen: 'Controlli le sue risposte', fast: 'Quasi finito',
      sendet: 'Cifratura e invio …', gesendet: 'Inviato', danke: 'Grazie!', danke_text: 'Le sue risposte sono arrivate cifrate allo studio. Ora può chiudere questa finestra.',
      unterschrift: 'Firma', neu_unterschreiben: 'Firma di nuovo', unterschrieben: 'firmato', pflicht: 'Risponda a questa domanda.', zahl: 'Inserisca un numero.',
      klein: 'Il numero è troppo piccolo (almeno {n}).', gross: 'Il numero è troppo grande (al massimo {n}).', datum: 'Scelga una data.', lang: 'Il testo è troppo lungo.',
      telefon: 'Inserisca un numero di telefono.', email: 'Inserisca un indirizzo e-mail valido.', einleitung: 'Risponda alle seguenti domande. Può tornare indietro in qualsiasi momento.',
      fehlgeschlagen: 'Invio non riuscito. Riprovi.', sprache: 'Lingua', sonstiges: 'Altro', sonstiges_fehlt: 'Scriva brevemente che cosa vale per Lei.'},
    es: {weiter: 'Siguiente', zurueck: 'Atrás', beginnen: 'Empezar', ueberspringen: 'Omitir', absenden: 'Enviar cifrado', ja: 'Sí', nein: 'No',
      geb: 'Por seguridad: su fecha de nacimiento', geb_fehlt: 'Introduzca su fecha de nacimiento.', schloss: 'Sus datos se cifran en este dispositivo. Solo su consulta puede leerlos.',
      frage: 'Pregunta {n} de {m}', hinweis: 'Nota', fragen: '{n} preguntas', bis_zu: 'Hasta {n} preguntas', gueltig: 'válido hasta el {d}', pruefen: 'Revise sus respuestas', fast: 'Casi listo',
      sendet: 'Cifrando y enviando …', gesendet: 'Enviado', danke: '¡Gracias!', danke_text: 'Sus respuestas han llegado cifradas a su consulta. Ya puede cerrar esta ventana.',
      unterschrift: 'Firma', neu_unterschreiben: 'Firmar de nuevo', unterschrieben: 'firmado', pflicht: 'Responda a esta pregunta.', zahl: 'Introduzca un número.',
      klein: 'El número es demasiado pequeño (al menos {n}).', gross: 'El número es demasiado grande (como máximo {n}).', datum: 'Elija una fecha.', lang: 'El texto es demasiado largo.',
      telefon: 'Introduzca un número de teléfono.', email: 'Introduzca una dirección de correo válida.', einleitung: 'Responda a las siguientes preguntas. Puede volver atrás en cualquier momento.',
      fehlgeschlagen: 'No se pudo enviar. Inténtelo de nuevo.', sprache: 'Idioma', sonstiges: 'Otro', sonstiges_fehlt: 'Escriba brevemente lo que corresponda.'}
  };
  var SP = 'de';
  function t(k, werte) {
    var s = (WOERTER[SP] || WOERTER.de)[k] || WOERTER.de[k] || k;
    Object.keys(werte || {}).forEach(function (w) { s = s.split('{' + w + '}').join(werte[w]); });
    return s;
  }
  function sprachSetzen(code) { SP = WOERTER[code] ? code : 'de'; }
  /** Text eines Bausteins in der gewählten Sprache (Sprachfassung der Praxis), sonst Deutsch. */
  function txt(bogen, b, feld) {
    var sp = SP !== 'de' && bogen && bogen.sprachen && bogen.sprachen[SP];
    var x = sp && sp.bausteine && sp.bausteine[b.id];
    return (x && x[feld]) || b[feld] || '';
  }
  function optText(bogen, b, i) {
    var sp = SP !== 'de' && bogen && bogen.sprachen && bogen.sprachen[SP];
    var x = sp && sp.bausteine && sp.bausteine[b.id];
    return (x && x.optionen && x.optionen[i]) || ((b.optionen || [])[i] || {}).text || '';
  }

  // ---- Logik des Fragebogens (auch unter Node testbar) -------------------------------------------------------------------

  /** Ist der Baustein sichtbar? „wenn“: nur zeigen, wenn die Antwort auf einen früheren Baustein passt. */
  function sichtbar(b, antworten) {
    if (!b.wenn || !b.wenn.id) return true;
    var w = antworten[b.wenn.id];
    if (b.wenn.op) {   // freie Eingaben (Text, Zahl, Datum …): „ausgefüllt“ oder „leer“
      var voll = w !== undefined && w !== null && !Array.isArray(w) && String(w).trim() !== '';
      return b.wenn.op === 'leer' ? !voll : voll;
    }
    if (w === undefined || w === null) return false;
    if (typeof w === 'string' && typeof b.wenn.wert === 'number') return false;   // eigener Text bei „Sonstiges“ ist keine Antwortnummer
    if (Array.isArray(w)) return w.indexOf(b.wenn.wert) >= 0;
    return String(w) === String(b.wenn.wert);
  }

  function folge(bogen, antworten) {
    var o = [];
    (bogen.bausteine || []).forEach(function (b) { if (sichtbar(b, antworten)) o.push(b); });
    return o;
  }

  function leer(b, w) {
    if (w === undefined || w === null || w === '') return true;
    if (Array.isArray(w)) return w.length === 0;
    return false;
  }

  /** Fehlertext oder '' für die Antwort auf einen Baustein. */
  function pruefen(b, w) {
    if (b.typ === 'info') return '';
    if (leer(b, w)) return b.pflicht ? t('pflicht') : '';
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

  /** Nur die Antworten sichtbarer Bausteine (versteckte werden nicht mitgeschickt). */
  function auswahl(bogen, antworten) {
    var o = {};
    folge(bogen, antworten).forEach(function (b) { if (b.typ !== 'info' && !leer(b, antworten[b.id])) o[b.id] = antworten[b.id]; });
    return o;
  }

  function antwortText(b, w, bogen) {
    if (leer(b, w)) return '–';
    if (b.typ === 'janein') return w === 'ja' ? t('ja') : t('nein');
    var eine = function (i) { return typeof i === 'string' ? t('sonstiges') + ': ' + i : optText(bogen, b, i); };
    if (b.typ === 'auswahl') return eine(w) || '–';
    if (b.typ === 'mehrfach') return w.map(eine).join(', ');
    if (b.typ === 'datum') { var d = String(w).split('-'); return d[2] + '.' + d[1] + '.' + d[0]; }
    if (b.typ === 'unterschrift') return t('unterschrieben');
    return String(w);
  }

  // ---- Oberfläche -----------------------------------------------------------------------------------------------------------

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
    var basis = main.getAttribute('data-basis') || '';
    var id = main.getAttribute('data-id') || '';
    var abdruckSoll = (location.hash || '').replace(/^#/, '');
    var z = {daten: null, antworten: {}, geb: '', pos: -1, fertig: false, aufgabe: null, zahl: null};
    var tablet = tabletLesen();
    schriftSetzen(schriftLesen(!!tablet));
    if (tablet) {
      if (/^\d{4}-\d{2}-\d{2}$/.test(tablet.geb || '')) z.geb = tablet.geb;
      var ruhe = null;
      var wecken = function () {
        clearTimeout(ruhe);
        ruhe = setTimeout(function () { tabletZurueck(tablet); }, z.fertig ? 8000 : 180000);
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
      var r = await fetch(basis + '/f/' + id + '/oeffnen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({code: code || ''})});
      var j = await r.json().catch(function () { return {}; });
      if (r.status === 403 && j.sms) { z.daten = {praxis: j.praxis || ''}; return codeSeite(j.fehler || ''); }
      if (!r.ok) return fehler(j.fehler || 'Der Fragebogen ist gerade nicht erreichbar. Bitte später erneut versuchen.');
      var soll = await abdruck(j.schluessel);
      if (!abdruckSoll || soll !== abdruckSoll) return fehler('Dieser Link ist unvollständig oder verändert. Bitte öffnen Sie ihn genau so, wie Sie ihn von der Praxis bekommen haben (z. B. den QR-Code erneut scannen).');
      z.daten = j;
      z.zahl = null;
      z.aufgabe = rechnen(j.ticket, j.bits).then(function (n) { z.zahl = n; return n; });
      z.aufgabe.catch(function () {});
      startSeite();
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

    function titel() {
      var sp = SP !== 'de' && z.daten.bogen && z.daten.bogen.sprachen && z.daten.bogen.sprachen[SP];
      return (sp && sp.titel) || z.daten.titel || 'Fragebogen';
    }
    function sprachAnzeigen() {
      main.setAttribute('lang', SP);
      main.setAttribute('dir', SP === 'ar' ? 'rtl' : 'ltr');
    }

    function startSeite() {
      leeren();
      sprachAnzeigen();
      var bogen = z.daten.bogen || {};
      kopf(titel());
      var b = el('section', 'inhalt');
      // Sprachwahl, wenn die Praxis Sprachfassungen angelegt hat
      var codes = ['de'].concat(Object.keys(bogen.sprachen || {}).filter(function (c) { return SPRACHEN[c]; }));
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
      var sp = SP !== 'de' && bogen.sprachen && bogen.sprachen[SP];
      b.appendChild(el('h2', '', titel()));
      b.appendChild(absaetze((sp && sp.einleitung) || bogen.einleitung || t('einleitung')));
      var anzahl = (bogen.bausteine || []).filter(function (x) { return x.typ !== 'info'; }).length;
      var bisZu = (bogen.bausteine || []).some(function (x) { return x.wenn; });
      var datum = new Date(z.daten.ablauf * 1000).toLocaleDateString(SP === 'de' ? 'de-DE' : SP);
      if (anzahl) b.appendChild(el('p', 'hinweis', t(bisZu ? 'bis_zu' : 'fragen', {n: anzahl}) + ' · ' + t('gueltig', {d: datum})));
      // Ohne Geburtsdatum (z. B. Anmeldung zur Lehrpraxis): die Praxis kennt es nicht und fragt nicht danach.
      var ohneGeb = bogen.ohne_geb === true;
      var g = el('input');
      if (!ohneGeb) {
        var l = el('label', 'feld');
        l.appendChild(el('span', '', t('geb')));
        g.type = 'date';
        g.max = new Date().toISOString().slice(0, 10);
        g.value = z.geb;
        l.appendChild(g);
        b.appendChild(l);
      }
      var meld = el('p', 'fehler');
      meld.hidden = true;
      b.appendChild(meld);
      main.appendChild(b);
      schloss();
      unten(null, function () {
        if (!ohneGeb && !/^\d{4}-\d{2}-\d{2}$/.test(g.value)) { meld.textContent = t('geb_fehlt'); meld.hidden = false; g.focus(); return; }
        z.geb = ohneGeb ? '' : g.value;
        z.pos = 0;
        frage();
      }, t('beginnen'));
    }

    function weiterGehen() {
      var f = folge(z.daten.bogen, z.antworten);
      z.pos++;
      if (z.pos >= f.length) uebersicht(); else frage();
    }
    function zurueckGehen() {
      z.pos--;
      if (z.pos < 0) { z.pos = -1; startSeite(); } else frage();
    }

    function frage() {
      var f = folge(z.daten.bogen, z.antworten);
      if (z.pos >= f.length) { uebersicht(); return; }
      var b = f[z.pos];
      var fragen = f.filter(function (x) { return x.typ !== 'info'; });
      var nr = fragen.indexOf(b) + 1;
      leeren();
      var bg = z.daten.bogen;
      kopf(titel(), b.typ === 'info' ? t('hinweis') : t('frage', {n: nr, m: fragen.length}), f.length ? z.pos / f.length : 0);
      var s = el('section', 'inhalt');
      if (b.frage) s.appendChild(el('h2', '', txt(bg, b, 'frage')));
      if (b.typ === 'info') s.appendChild(absaetze(txt(bg, b, 'text')));
      if (b.hilfe) s.appendChild(el('p', 'hinweis', txt(bg, b, 'hilfe')));
      var meld = el('p', 'fehler');
      meld.hidden = true;
      var setzen = function (w) { if (leer(b, w)) delete z.antworten[b.id]; else z.antworten[b.id] = w; };
      // Vorbelegte Antwort der Praxis: gilt, solange der Patient nichts anderes gewählt hat.
      if (b.typ === 'auswahl' && z.antworten[b.id] === undefined && typeof b.vorwahl === 'number' && (b.optionen || [])[b.vorwahl]) setzen(b.vorwahl);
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

      if (b.typ === 'janein' || b.typ === 'auswahl' || b.typ === 'skala') {
        sofort = true;
        var liste = el('div', 'wahl');
        var optionen = [];
        if (b.typ === 'janein') optionen = [{w: 'ja', t: t('ja')}, {w: 'nein', t: t('nein')}];
        else if (b.typ === 'auswahl') optionen = (b.optionen || []).map(function (o, i) { return {w: i, t: optText(bg, b, i)}; });
        else {
          var min = typeof b.min === 'number' ? b.min : 0;
          var max = typeof b.max === 'number' ? b.max : 5;
          for (var n = min; n <= max; n++) optionen.push({w: n, t: n === min ? txt(bg, b, 'links') : (n === max ? txt(bg, b, 'rechts') : ''), zahl: String(n)});
        }
        var eigenAn = b.typ === 'auswahl' && b.sonstiges && typeof wert === 'string';
        optionen.forEach(function (o) {
          var k = el('button', 'option' + (b.typ === 'janein' ? ' halb' : ''));
          k.type = 'button';
          if (o.zahl !== undefined) k.appendChild(el('span', 'zahl', o.zahl));
          k.appendChild(el('span', '', o.t));
          k.setAttribute('aria-pressed', String(wert === o.w));
          k.addEventListener('click', function () {
            setzen(o.w);
            eigenAn = false;
            if (sonstFeld) sonstFeld.hidden = true;
            liste.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
            k.setAttribute('aria-pressed', 'true');
            setTimeout(weiterGehen, 220);
          });
          liste.appendChild(k);
        });
        if (b.typ === 'auswahl' && b.sonstiges) {
          sonstKnopf(eigenAn, liste, false, function (k) {
            liste.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
            k.setAttribute('aria-pressed', 'true');
            eigenAn = true;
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
      } else if (b.typ === 'mehrfach') {
        var gewaehlt = Array.isArray(wert) ? wert.slice() : [];
        var ml = el('div', 'wahl');
        (b.optionen || []).forEach(function (o, i) {
          var k = el('button', 'option mehr', optText(bg, b, i));
          k.type = 'button';
          k.setAttribute('aria-pressed', String(gewaehlt.indexOf(i) >= 0));
          k.addEventListener('click', function () {
            var p = gewaehlt.indexOf(i);
            if (p >= 0) gewaehlt.splice(p, 1); else gewaehlt.push(i);
            gewaehlt.sort(function (a, c) { return a - c; });
            k.setAttribute('aria-pressed', String(p < 0));
          });
          ml.appendChild(k);
        });
        var eigen = gewaehlt.filter(function (x) { return typeof x === 'string'; })[0];
        gewaehlt = gewaehlt.filter(function (x) { return typeof x === 'number'; });
        var mehrEigen = b.sonstiges ? sonstKnopf(eigen !== undefined, ml, true, function (k) { k.setAttribute('aria-pressed', String(k.getAttribute('aria-pressed') !== 'true')); }) : null;
        if (mehrEigen && eigen !== undefined) sonstFeld.value = eigen;
        s.appendChild(ml);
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
        var loeschen = knopf(t('neu_unterschreiben'), 'klein', function () { strich = false; ctx.clearRect(0, 0, c.width, c.height); delete z.antworten[b.id]; });
        s.appendChild(loeschen);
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
        c.addEventListener('pointerdown', function (e) { if (!ctx) return; zeichnen = true; vorher = punkt(e); c.setPointerCapture(e.pointerId); e.preventDefault(); });
        c.addEventListener('pointermove', function (e) {
          if (!zeichnen || !ctx) return;
          var p = punkt(e);
          ctx.beginPath(); ctx.moveTo(vorher.x, vorher.y); ctx.lineTo(p.x, p.y); ctx.stroke();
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
        var eingabe = el(b.typ === 'textlang' ? 'textarea' : 'input', 'eingabe');
        if (b.typ === 'datum') eingabe.type = 'date';
        if (b.typ === 'zahl') { eingabe.inputMode = 'decimal'; eingabe.autocomplete = 'off'; }
        if (b.typ === 'telefon') { eingabe.type = 'tel'; eingabe.autocomplete = 'tel'; eingabe.maxLength = 30; }
        if (b.typ === 'email') { eingabe.type = 'email'; eingabe.autocomplete = 'email'; eingabe.maxLength = 254; }
        if (b.typ === 'text') eingabe.maxLength = 300;
        if (b.typ === 'textlang') { eingabe.maxLength = 3000; eingabe.rows = 5; }
        eingabe.value = wert === undefined ? '' : String(wert);
        eingabe.setAttribute('aria-label', txt(bg, b, 'frage') || 'Antwort');
        s.appendChild(eingabe);
        if (b.einheit) s.appendChild(el('span', 'einheit', txt(bg, b, 'einheit')));
        lesen = function () { return eingabe.value.trim(); };
        setTimeout(function () { eingabe.focus(); }, 0);
        if (b.typ !== 'textlang') eingabe.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); weiter(); } });
      }
      s.appendChild(meld);
      main.appendChild(s);
      schloss();
      var weiter = function () {
        sonstLeer = null;
        if (lesen) setzen(lesen());
        if (sonstLeer) { meld.textContent = t('sonstiges_fehlt'); meld.hidden = false; sonstFeld.focus(); return; }
        var f2 = pruefen(b, z.antworten[b.id]);
        if (f2) { meld.textContent = f2; meld.hidden = false; return; }
        weiterGehen();
      };
      unten(function () { if (lesen) setzen(lesen()); zurueckGehen(); }, weiter, sofort && !b.pflicht && leer(b, wert) ? t('ueberspringen') : t('weiter'));
    }

    function uebersicht() {
      var f = folge(z.daten.bogen, z.antworten);
      z.pos = f.length;
      leeren();
      kopf(titel(), t('fast'), 1);
      var s = el('section', 'inhalt');
      s.appendChild(el('h2', '', t('pruefen')));
      var dl = el('ol', 'pruef');
      f.forEach(function (b, i) {
        if (b.typ === 'info') return;
        var li = el('li');
        var k = el('button', 'zeile');
        k.type = 'button';
        k.appendChild(el('span', 'f', txt(z.daten.bogen, b, 'frage')));
        k.appendChild(el('span', 'a', antwortText(b, z.antworten[b.id], z.daten.bogen)));
        k.addEventListener('click', function () { z.pos = i; frage(); });
        li.appendChild(k);
        dl.appendChild(li);
      });
      s.appendChild(dl);
      var status = el('p', 'status');
      status.setAttribute('role', 'status');
      s.appendChild(status);
      main.appendChild(s);
      schloss();
      var u = unten(function () { z.pos = f.length - 1; frage(); }, async function () {
        var k = u.querySelector('.haupt');
        k.disabled = true;
        status.textContent = t('sendet');
        try {
          var zahl = await z.aufgabe;
          var paket = await verschluesseln({v: 1, id: id, geburtsdatum: z.geb, sprache: SP, antworten: auswahl(z.daten.bogen, z.antworten), gesendet: new Date().toISOString()}, z.daten.schluessel, id);
          var r = await fetch(basis + '/f/' + id + '/senden', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ticket: z.daten.ticket, zahl: zahl, webseite: '', paket: paket})});
          var j = await r.json().catch(function () { return {}; });
          if (!r.ok || !j.ok) throw new Error(j.fehler || t('fehlgeschlagen'));
          z.fertig = true;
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
      main.appendChild(s);
      if (tablet) { unten(null, function () { tabletZurueck(tablet); }, 'Fertig'); z.wecken(); }
    }

    window.addEventListener('beforeunload', function (e) { if (!tablet && z.pos >= 0 && !z.fertig) { e.preventDefault(); e.returnValue = ''; } });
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

  if (typeof window !== 'undefined') window.PraxisherzFormular = {verschluesseln: verschluesseln, abdruck: abdruck, rechnen: rechnen, b64: b64, vonB64: vonB64, tabletLesen: tabletLesen, tabletZurueck: tabletZurueck, schriftLesen: schriftLesen, schriftSetzen: schriftSetzen, schriftWahl: schriftWahl};
  if (typeof module === 'object' && module.exports) {
    module.exports = {verschluesseln: verschluesseln, abdruck: abdruck, rechnen: rechnen, nullBits: nullBits, sichtbar: sichtbar, folge: folge, pruefen: pruefen, auswahl: auswahl, antwortText: antwortText, sprachSetzen: sprachSetzen, txt: txt, t: t, WOERTER: WOERTER, schriftStufe: schriftStufe};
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
