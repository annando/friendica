# Table listen-track

Tracks as they are received in listen activities, before any normalisation

## Fields

| Field            | Description                                                             | Type             | Null | Key | Default             | Extra          |
| ---------------- | ----------------------------------------------------------------------- | ---------------- | ---- | --- | ------------------- | -------------- |
| id               | sequential ID                                                           | int unsigned     | NO   | PRI | NULL                | auto_increment |
| hash             | SHA-256 hash of the lowercased artist, title and album                  | varbinary(64)    | NO   |     | NULL                |                |
| artist           | Artist as received                                                      | varchar(255)     | NO   |     |                     |                |
| title            | Title as received                                                       | varchar(255)     | NO   |     |                     |                |
| album            | Album as received                                                       | varchar(255)     | YES  |     | NULL                |                |
| length           | Length of the track in milliseconds                                     | int unsigned     | YES  |     | NULL                |                |
| musicbrainz-id   | MusicBrainz recording id as received                                    | varbinary(36)    | YES  |     | NULL                |                |
| track-id         | Link to the track table, empty when the track hadn't been found yet     | int unsigned     | YES  |     | NULL                |                |
| resolve-attempts | Number of unsuccessful attempts to find the track at the music services | tinyint unsigned | NO   |     | 0                   |                |
| next-resolve     | Date of the next attempt to find the track at the music services        | datetime         | YES  |     | NULL                |                |
| created          | Creation date                                                           | datetime         | NO   |     | 0001-01-01 00:00:00 |                |

## Indexes

| Name                  | Fields                 |
| --------------------- | ---------------------- |
| PRIMARY               | id                     |
| hash                  | UNIQUE, hash           |
| track-id_next-resolve | track-id, next-resolve |

## Foreign keys

| Field | Target Table | Target Field |
|-------|--------------|--------------|
| track-id | [track](help/spec/database/db-track) | id |

Return to [database documentation](help/spec/database/index)
