# Subsonic API

* [Using the APIs](help/spec/api/index)

## Overview

Friendica provides a part of the [Subsonic API](https://www.subsonic.org/pages/api.jsp) with the extensions of [OpenSubsonic](https://opensubsonic.github.io/).
Only the podcasts are supported, the channels are the audio podcasts that the user is subscribed to.
There is no music library, the library endpoints return empty lists.

The server address that is entered in the client is the base address of the Friendica node, e.g. `https://friendica.example.org`.
All endpoints accept GET and POST requests, with and without the `.view` suffix.

## Authentication

The Subsonic API uses a separate password that the user creates in the settings under "Connected apps".
It can be renewed there and the access can be disabled again.
The account password isn't accepted, so it never appears in the URLs of the requests.
Without a Subsonic password the API is disabled for the user.

The client sends the nickname in the parameter `u`.
Both kinds of authentication are supported:

- The password in `p`, either in plain text or hex encoded with the `enc:` prefix.
- The token in `t` with the salt in `s`, where the token is `md5(password + salt)`.

API keys aren't supported, requests with an API key return the error 42.

## Differences

- The episode id (`ep-<id>`) is used for streaming as well.
  Channel ids have got the form `pc-<id>`.
- Episodes aren't downloaded to the server, their status is always `completed`.
  `stream` and `download` redirect to the audio file of the podcast.
  The parameters for transcoding are ignored.
- `getCoverArt` redirects to the picture of the channel or the episode.
- `scrobble` marks the episode as seen, like opening it in the web interface.
  This happens also with `submission=false`, the notification that the playback has started.
- `savePlayQueue` doesn't store the play queue, but marks the current episode as seen.
  Some clients like DSub don't scrobble by default.
- `getPodcasts` returns up to 50 episodes per channel.
- `createPodcastChannel` subscribes to the feed.
  It appears as a channel when the first poll has detected that it is an audio podcast.
- `deletePodcastChannel` unfollows the feed.
- `refreshPodcasts` polls all channels of the user.
- `deletePodcastEpisode` marks the episode as seen and removes its bookmark.
  `downloadPodcastEpisode` does nothing, since every episode can be played directly.
- The `playCount` of an episode is 1 when it has been seen, otherwise 0.
  An episode is seen as soon as it is played or opened in the web interface, so this doesn't mean that it has been played completely.
- Bookmarks are only possible for episodes.
  The 100 most recent bookmarks are kept, the position is returned in `bookmarkPosition` of the episode as well.
- Unsupported endpoints return the error 0.

## Implemented endpoints

- createBookmark
- createPodcastChannel
- deleteBookmark
- deletePodcastChannel
- deletePodcastEpisode
- download
- downloadPodcastEpisode
- getBookmarks
- getCoverArt
- getLicense
- getNewestPodcasts
- getOpenSubsonicExtensions (without authentication)
- getPodcastEpisode
- getPodcasts
- getUser
- ping
- refreshPodcasts
- savePlayQueue
- scrobble
- stream

## Endpoints with empty results

- getAlbumList
- getAlbumList2
- getArtists
- getGenres
- getIndexes
- getInternetRadioStations
- getMusicFolders
- getNowPlaying
- getPlayQueue
- getPlaylists
- getRandomSongs
- getScanStatus
- getShares
- getSimilarSongs
- getSimilarSongs2
- getSongsByGenre
- getStarred
- getStarred2
- getTopSongs
- getVideos
- search2
- search3
- startScan
