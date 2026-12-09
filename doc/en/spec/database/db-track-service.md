# Table track-service

Links to a track at music services

## Fields

| Field      | Description                                                                                                                             | Type             | Null | Key | Default | Extra |
| ---------- | --------------------------------------------------------------------------------------------------------------------------------------- | ---------------- | ---- | --- | ------- | ----- |
| track-id   | Link to the track table                                                                                                                 | int unsigned     | NO   | PRI | NULL    |       |
| service    | Music service (1 = Spotify, 2 = Deezer, 3 = YouTube, 4 = Apple Music, 5 = Tidal, 6 = SoundCloud, 7 = Bandcamp, 8 = Audius, 9 = Jamendo) | tinyint unsigned | NO   | PRI | NULL    |       |
| service-id | Id of the track at the music service, if it can be taken from the link                                                                  | varbinary(64)    | YES  |     | NULL    |       |
| url        | Link to the track at the music service                                                                                                  | varbinary(383)   | NO   |     |         |       |

## Indexes

| Name               | Fields              |
| ------------------ | ------------------- |
| PRIMARY            | track-id, service   |
| service_service-id | service, service-id |

## Foreign keys

| Field | Target Table | Target Field |
|-------|--------------|--------------|
| track-id | [track](help/spec/database/db-track) | id |

Return to [database documentation](help/spec/database/index)
