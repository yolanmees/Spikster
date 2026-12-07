# Databases

Spikster manages MySQL databases and users from the panel and the REST API.

## Create a database and user

1. Open **Sites** and choose a site.
2. Go to the database section.
3. Create the database.
4. Create a user and set a strong password.
5. Link the user to the database with the rights you need.

Rights can be set to read only, write only or admin. The same rights are available through the API.

## Common tasks

The panel supports:

- Creating and deleting databases
- Creating users and resetting passwords
- Linking users to databases with scoped rights
- Database cloning
- Renaming databases
- Importing and exporting database dumps
- Point in time restore from a backup
- Restoring to another site on the same or another managed server

## Restore safety

A restore runs as a background job. Preview a dump before import when the panel offers a preview. The panel checks for conflicts before it writes into an existing database.

See [Backups](backups.md) for the backup side of restores.
