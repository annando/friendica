# ListenBrainz API

* [Using the APIs](help/spec/api/index)

## Overview

Friendica provides a subset of the [ListenBrainz API](https://listenbrainz.readthedocs.io/en/latest/users/api/core.html), so that scrobbler apps can submit the tracks a user listens to and show the listening history.
The API URL is `https://<your-server>/api/listenbrainz/`, apps that support custom ListenBrainz servers add the path of the endpoint to it.

## Authentication

The endpoints don't use the authentication that is described in [Using the APIs](help/spec/api/index#authentication).
Users generate a token in the settings under "Scrobbling".
The token is sent in the header `Authorization: Token <token>`.
It only allows the submission of listens.
The endpoints that return listens and statistics don't need a token, like at ListenBrainz the listens of a user are public.

## Implemented endpoints

### POST api/listenbrainz/1/submit-listens

Accepts the `listen_type` values `single`, `playing_now` and `import`.
Listens of the type `single` are stored and sent to the followers of the user.
Listens of the type `import` are only stored, so that the followers don't receive old listens.
Listens of the type `playing_now` aren't stored, the track is kept as the currently playing track until it should have ended, or for 10 minutes when its length is unknown.

Friendica uses the fields `artist_name`, `track_name` and `release_name` of `track_metadata` and the fields `duration_ms`, `duration` and `recording_mbid` of `additional_info`.
A listen that is submitted again with the same `listened_at` and track is stored only once.

The response is `{"status": "ok"}`.
With the query parameter `return_msid` and a single track, it also contains the `recording_msid` of the track.
Friendica derives it from artist, title and album, so it differs from the MessyBrainz id at ListenBrainz.
Errors are returned like `{"code": 400, "error": "<message>"}`.

### GET api/listenbrainz/1/validate-token

Returns `{"code": 200, "message": "Token valid.", "valid": true, "user_name": "<nickname>"}` for a valid token and `{"code": 200, "message": "Token invalid.", "valid": false}` otherwise.
The token can also be sent in the query parameter `token`.

### GET api/listenbrainz/1/user/:user_name/listens

Returns the listens of a user, newest first.
Supports the parameters `count` (default 25, at most 1000), `max_ts` and `min_ts`.
When only `min_ts` is given, the listens right after it are returned.

### GET api/listenbrainz/1/user/:user_name/listen-count

Returns `{"payload": {"count": <number of listens>}}`.

### GET api/listenbrainz/1/user/:user_name/playing-now

Returns the currently playing track that had been submitted with the type `playing_now`.

### GET api/listenbrainz/1/user/:user_name/following

Friendica doesn't have ListenBrainz follows, the list is always empty.

### GET api/listenbrainz/1/stats/user/:user_name/artists, releases and recordings

Returns the most played artists, releases or recordings.
Supports the parameters `count` (default 25, at most 100), `offset` and `range`.
The statistics are calculated on request.
The ranges `week`, `month`, `quarter`, `half_yearly` and `year` are the last complete week, month, quarter, half year or year, the ranges starting with `this_` end now.
Recordings are grouped by artist and title, releases by artist and album.
The releases and recordings contain the ids of the [album cover](#album-covers), other MusicBrainz ids aren't returned.

## Album covers

Like ListenBrainz, Friendica doesn't return links to the album covers, but their ids at the [Cover Art Archive](https://musicbrainz.org/doc/Cover_Art_Archive/API).
The fields are `caa_id`, `caa_release_mbid` and `release_mbid`.
Listens and the currently playing track contain them in `mbid_mapping`, the statistics in the entries for releases and recordings.
The link to a cover is `https://coverartarchive.org/release/<caa_release_mbid>/<caa_id>-500.jpg`.

The covers are searched in the background, so they are missing directly after a track had been submitted for the first time.
The track is searched at MusicBrainz by its `recording_mbid`, or at Deezer and MusicBrainz by its artist and title.
Tracks whose cover is only known by Deezer have a cover on the web pages, but not in the API.
The search can be disabled with the config value `system.listen_track_lookup`.

## Federation

The listens are sent as public `Listen` activities.
The track is embedded in the format of Funkwhale:

```json
{
	"@context": ["https://www.w3.org/ns/activitystreams", "https://w3id.org/security/v1", "https://funkwhale.audio/ns"],
	"id": "https://friendica.example/activity/7c1e…",
	"type": "Listen",
	"actor": "https://friendica.example/profile/alice",
	"published": "2026-12-22T10:00:00Z",
	"to": ["https://www.w3.org/ns/activitystreams#Public"],
	"cc": ["https://friendica.example/followers/alice"],
	"object": {
		"type": "Track",
		"id": "https://friendica.example/activity/7c1e…#track",
		"name": "Blink Twice",
		"artist_credit": [{"type": "ArtistCredit", "artist": {"type": "Artist", "name": "Rose Gray"}, "credit": "Rose Gray", "joinphrase": "", "index": 0}],
		"album": {"type": "Album", "name": "Louder, Please"},
		"duration": "PT3M20.248S",
		"musicbrainzId": "0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e"
	}
}
```

Friendica only uses an embedded track when its id belongs to the host of the actor, otherwise the track is fetched.
Funkwhale fetches the track by its id, which Friendica doesn't serve yet, so Funkwhale doesn't accept these listens.

## Non-implemented endpoints

- POST api/listenbrainz/1/delete-listen
- GET api/listenbrainz/1/stats/user/:user_name/listening-activity
- All other endpoints of the statistics, social, feedback and recommendation APIs
