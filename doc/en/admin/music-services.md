# Music services for played tracks

Friendica receives the tracks that contacts listened to as "Listen" activities (scrobbles).
They are shown in the "Music" tab of the contact.

To link these tracks and to show album covers, Friendica searches them at several music services.
The search runs in the background and only once per track.
Artist, title and album of the tracks are sent to the music services.

## Search order

1. **MusicBrainz**: When the activity contains a MusicBrainz id, the track is fetched directly.
2. **Deezer**: The track is searched at Deezer. When Deezer knows the ISRC of the track, the exact recording is fetched from MusicBrainz.
3. **MusicBrainz**: The track is searched at MusicBrainz.
4. **iTunes**: The track is searched in the iTunes Store.
5. **Audius**: The track is searched at Audius, a decentralised platform where artists upload their music.
6. **Jamendo**: The track is searched at Jamendo, a platform for music under Creative Commons licenses. This requires a client id.
7. **YouTube**: The track is searched at YouTube. This requires an API key.

The search stops with the first service that knows the track.
Audius is always asked, so that a track found at a commercial service also gets a link to Audius when it is available there.
When an API key for YouTube is configured, a found track without a YouTube link is additionally searched at YouTube.

Tracks that aren't found are searched again after one, two, four, eight and sixteen days.

## Configuration

All settings are made in `config/local.config.php`.

### Disabling the search

The search is enabled by default.
To disable it:

    'system' => [
        'listen_track_lookup' => false,
    ],

### Player

With song.link enabled, the title of a track links to its song.link page.
The menu of a track then additionally contains a player that offers several music services.

    'system' => [
        'songlink' => true,
    ],

This setting also affects embedded music in posts.

### Jamendo

The Jamendo API requires a client id:

1. Create an account at [devportal.jamendo.com](https://devportal.jamendo.com).
2. Create a new application there.
3. Enter the client id of the application in `config/local.config.php`:

        'system' => [
            'jamendo_client_id' => 'your client id',
        ],

Please read the terms of use of the Jamendo API, a commercial use requires a separate agreement.

### YouTube

The search at YouTube requires an API key for the YouTube Data API v3.
An OAuth authorisation isn't needed, since only public videos are searched.

1. Open the [Google Cloud Console](https://console.cloud.google.com/) and create a project.
2. Enable the "YouTube Data API v3" under "APIs & Services" → "Library".
3. Create an API key under "APIs & Services" → "Credentials" → "Create credentials" → "API key".
4. Restrict the key to the "YouTube Data API v3". Optionally restrict it to the IP address of your server.
5. Enter the key in `config/local.config.php`:

        'system' => [
            'youtube_api_key' => 'your API key',
        ],

Only the tracks of the "Artist - Topic" channels are taken.
YouTube creates these channels automatically for the music that labels distribute, so these tracks are also available at YouTube Music.
The links lead to YouTube Music.

The API has a daily quota of 10,000 units.
A search costs 100 units, checking the length of the found videos another unit.
So about 99 tracks per day can be searched at YouTube.
The quota is reset at midnight Pacific Time.
When the quota is exhausted or the key is invalid, a warning is written to the log and YouTube isn't asked again in the current search run.
Tracks that are found during that time don't get a YouTube link afterwards.
A higher quota can be requested from Google.
