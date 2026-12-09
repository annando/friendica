# Table track-genre

Genres of a track

## Fields

| Field    | Description             | Type         | Null | Key | Default | Extra |
| -------- | ----------------------- | ------------ | ---- | --- | ------- | ----- |
| track-id | Link to the track table | int unsigned | NO   | PRI | NULL    |       |
| genre    | Name of the genre       | varchar(64)  | NO   | PRI | NULL    |       |

## Indexes

| Name    | Fields          |
| ------- | --------------- |
| PRIMARY | track-id, genre |
| genre   | genre           |

## Foreign keys

| Field | Target Table | Target Field |
|-------|--------------|--------------|
| track-id | [track](help/spec/database/db-track) | id |

Return to [database documentation](help/spec/database/index)
