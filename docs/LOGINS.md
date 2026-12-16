# CAPTrack demo logins

These accounts are created by the demo seeder:

```
php artisan migrate:fresh
php artisan db:seed --class=DemoSeeder
```

**Password for every account: `password`**

On the login page, first choose the team, then enter the email and password.

## Corporate (3)

| Name | Email | Password |
| --- | --- | --- |
| Rafi Hasan | rafi@captrack.test | password |
| Mehjabin Sultana | mehjabin@captrack.test | password |
| Farhan Chowdhury | farhan@captrack.test | password |

## Admin (3)

| Name | Email | Password |
| --- | --- | --- |
| Tasnim Rahman | tasnim@captrack.test | password |
| Ayon Das | ayon@captrack.test | password |
| Nadia Karim | nadia@captrack.test | password |

## Provision (3)

| Name | Email | Password |
| --- | --- | --- |
| Imran Kabir | imran@captrack.test | password |
| Nusrat Jahan | nusrat@captrack.test | password |
| Rakib Hasan | rakib@captrack.test | password |

## Coordinator (2)

| Name | Email | Password |
| --- | --- | --- |
| Sabbir Ahmed | sabbir@captrack.test | password |
| Anika Tabassum | anika@captrack.test | password |

## Notes

- These are demo accounts for the course project only. Do not use these passwords on a real system.
- The Coordinator can add more members on the Members page (`/coordinator/members`).
- If you use the default seeder instead (`php artisan migrate:fresh --seed`), the accounts are different (`corporate@captrack.test`, `admin@captrack.test`, `provision@captrack.test`, `provision2@captrack.test`, `coordinator@captrack.test`), and the password is still `password`.
