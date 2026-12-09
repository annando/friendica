# Musikdienste für gespielte Titel

Friendica empfängt die Titel, die Kontakte gehört haben, als „Listen“-Aktivitäten (Scrobbles).
Sie werden im Reiter „Musik“ des Kontakts angezeigt.

Um diese Titel zu verlinken und Album-Cover anzuzeigen, sucht Friendica sie bei mehreren Musikdiensten.
Die Suche läuft im Hintergrund und nur einmal pro Titel.
Dabei werden Künstler, Titel und Album an die Musikdienste übertragen.

## Reihenfolge der Suche

1. **MusicBrainz**: Enthält die Aktivität eine MusicBrainz-ID, wird der Titel direkt abgerufen.
2. **Deezer**: Der Titel wird bei Deezer gesucht. Kennt Deezer den ISRC des Titels, wird die genaue Aufnahme von MusicBrainz abgerufen.
3. **MusicBrainz**: Der Titel wird bei MusicBrainz gesucht.
4. **iTunes**: Der Titel wird im iTunes Store gesucht.
5. **Audius**: Der Titel wird bei Audius gesucht, einer dezentralen Plattform, auf der Kunstschaffende ihre Musik hochladen.
6. **Jamendo**: Der Titel wird bei Jamendo gesucht, einer Plattform für Musik unter Creative-Commons-Lizenzen. Dafür ist eine Client-ID nötig.
7. **YouTube**: Der Titel wird bei YouTube gesucht. Dafür ist ein API-Schlüssel nötig.

Die Suche endet beim ersten Dienst, der den Titel kennt.
Audius wird immer gefragt, damit ein bei einem kommerziellen Dienst gefundener Titel auch einen Link zu Audius bekommt, wenn er dort verfügbar ist.
Ist ein API-Schlüssel für YouTube eingetragen, wird ein gefundener Titel ohne YouTube-Link zusätzlich bei YouTube gesucht.

Nicht gefundene Titel werden nach einem, zwei, vier, acht und sechzehn Tagen erneut gesucht.

## Konfiguration

Alle Einstellungen werden in der `config/local.config.php` vorgenommen.

### Suche abschalten

Die Suche ist standardmäßig aktiv.
So wird sie abgeschaltet:

    'system' => [
        'listen_track_lookup' => false,
    ],

### Player

Mit aktiviertem song.link verweist der Titel eines Tracks auf dessen song.link-Seite.
Das Menü eines Tracks enthält dann zusätzlich einen Player, der mehrere Musikdienste anbietet.

    'system' => [
        'songlink' => true,
    ],

Diese Einstellung wirkt sich auch auf eingebettete Musik in Beiträgen aus.

### Jamendo

Die Jamendo-API benötigt eine Client-ID:

1. Lege ein Konto auf [devportal.jamendo.com](https://devportal.jamendo.com) an.
2. Erstelle dort eine neue Anwendung.
3. Trage die Client-ID der Anwendung in die `config/local.config.php` ein:

        'system' => [
            'jamendo_client_id' => 'deine Client-ID',
        ],

Bitte lies die Nutzungsbedingungen der Jamendo-API, eine kommerzielle Nutzung erfordert eine gesonderte Vereinbarung.

### YouTube

Die Suche bei YouTube benötigt einen API-Schlüssel für die YouTube Data API v3.
Eine OAuth-Autorisierung ist nicht nötig, da nur öffentliche Videos gesucht werden.

1. Öffne die [Google Cloud Console](https://console.cloud.google.com/) und lege ein Projekt an.
2. Aktiviere die „YouTube Data API v3“ unter „APIs & Dienste“ → „Bibliothek“.
3. Erstelle einen API-Schlüssel unter „APIs & Dienste“ → „Anmeldedaten“ → „Anmeldedaten erstellen“ → „API-Schlüssel“.
4. Beschränke den Schlüssel auf die „YouTube Data API v3“. Optional kannst du ihn auf die IP-Adresse deines Servers beschränken.
5. Trage den Schlüssel in die `config/local.config.php` ein:

        'system' => [
            'youtube_api_key' => 'dein API-Schlüssel',
        ],

Es werden nur die Titel der „Artist - Topic“-Kanäle übernommen.
YouTube legt diese Kanäle automatisch für die Musik an, die von Labels vertrieben wird, daher sind diese Titel auch bei YouTube Music verfügbar.
Die Links führen zu YouTube Music.

Die API hat ein tägliches Kontingent von 10.000 Einheiten.
Eine Suche kostet 100 Einheiten, die Prüfung der Länge der gefundenen Videos eine weitere Einheit.
Damit können etwa 99 Titel pro Tag bei YouTube gesucht werden.
Das Kontingent wird um Mitternacht pazifischer Zeit zurückgesetzt.
Ist das Kontingent erschöpft oder der Schlüssel ungültig, wird eine Warnung ins Log geschrieben und YouTube im laufenden Suchdurchgang nicht mehr gefragt.
Titel, die in dieser Zeit gefunden werden, erhalten nachträglich keinen YouTube-Link.
Ein höheres Kontingent kann bei Google beantragt werden.
