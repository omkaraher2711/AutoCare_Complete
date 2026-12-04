# AutoCarePro flow-alignment setup

## Database updates
Run these SQL files once in phpMyAdmin/MySQL, in this order:
1. `database/migrations/2026_feedback_ratings.sql`

The existing base schema and previously supplied migrations remain required for the rest of the application.

## New API modules
- `api/maintenance_insights.php`: owner/admin rule-based maintenance suggestions.
- `api/analytics.php`: database-backed booking, completion, revenue and monthly trend metrics for admin/garage roles.
- `api/feedback.php`: submit one 1–5 star rating for a completed booking and retrieve role-scoped feedback.
- `api/reminders.php`: authenticated reminder listing/acknowledgement; generation is CLI-only and sends email before marking a reminder as sent.

## Daily reminder scheduler
Configure `backend/.env` from `.env.example`, then run once daily using cron or Windows Task Scheduler:
`php /absolute/path/to/AutoCarePro_Gmail_SMTP_implemented/project/backend/api/reminders.php generate`

Do not expose the `.env` file publicly. Use HTTPS in production. Configure database backups and restrict write access to the backend configuration directory.

## Booking time handling
The booking wizard displays 12-hour labels (for example `02:00 PM`). The data layer now converts these to `14:00` before sending the API request, preventing fallback to 10:00 AM.

## Architecture boundary
Maintenance insights in this release are transparent rule-based recommendations using saved service dates, intervals and mileage. They are not a trained machine-learning fault-detection model. SMS, maps/geolocation, cloud object storage, and predictive ML still require provider credentials, services, and/or model development.


## Admin dashboards
- The Admin Reminders page now reads the authenticated reminder queue from `api/reminders.php`; it does not display sample customers or claim that a batch was sent.
- The Reports & Analytics charts now request `api/analytics.php`. They display an explicit unavailable message instead of fabricated chart values when the database/API cannot be reached.
- Reminder generation is a server-side CLI task only. Do not expose a browser button that pretends to run the scheduler. Configure Windows Task Scheduler or cron to execute the documented PHP command daily.
