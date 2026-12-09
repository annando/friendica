# Table track

Tracks with the data of the music service they had been found at

## Fields

| Field          | Description                                                                                                    | Type             | Null | Key | Default             | Extra          |
| -------------- | -------------------------------------------------------------------------------------------------------------- | ---------------- | ---- | --- | ------------------- | -------------- |
| id             | sequential ID                                                                                                  | int unsigned     | NO   | PRI | NULL                | auto_increment |
| source         | Music service the data is from (1 = MusicBrainz, 2 = Deezer, 3 = iTunes, 4 = Audius, 5 = Jamendo, 6 = YouTube) | tinyint unsigned | NO   |     | NULL                |                |
| source-id      | Id of the track at the music service                                                                           | varbinary(64)    | NO   |     | NULL                |                |
| artist         | Artist                                                                                                         | varchar(255)     | NO   |     |                     |                |
| title          | Title of the track                                                                                             | varchar(255)     | NO   |     |                     |                |
| album          | Album                                                                                                          | varchar(255)     | YES  |     | NULL                |                |
| length         | Length of the track in milliseconds                                                                            | int unsigned     | YES  |     | NULL                |                |
| isrc           | International Standard Recording Code                                                                          | varbinary(12)    | YES  |     | NULL                |                |
| musicbrainz-id | MusicBrainz recording id                                                                                       | varbinary(36)    | YES  |     | NULL                |                |
| url            | Link to the track at the music service                                                                         | varbinary(383)   | NO   |     |                     |                |
| album-image    | Link to the album cover                                                                                        | varbinary(383)   | YES  |     | NULL                |                |
| release-date   | Release date (YYYY, YYYY-MM or YYYY-MM-DD)                                                                     | varbinary(10)    | YES  |     | NULL                |                |
| explicit       | The track has explicit lyrics                                                                                  | boolean          | YES  |     | NULL                |                |
| created        | Creation date                                                                                                  | datetime         | NO   |     | 0001-01-01 00:00:00 |                |
| updated        | Date of the last update                                                                                        | datetime         | NO   |     | 0001-01-01 00:00:00 |                |

## Indexes

| Name             | Fields                    |
| ---------------- | ------------------------- |
| PRIMARY          | id                        |
| source_source-id | UNIQUE, source, source-id |
| isrc             | isrc                      |
| musicbrainz-id   | musicbrainz-id            |


Return to [database documentation](help/spec/database/index)
