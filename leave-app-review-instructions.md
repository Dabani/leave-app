# Leave App Deep Analysis and Bug fixing

1. Make a deep audit of the repository https://github.com/dabani/leave-app to detect all errors especially the 50x and 40x and their root cause, then fix them.

2. The application lack multiple automated tests, kindly develop them

3. Upgrade the application by adding the soft delete capability: The Admin, the HR, the Assessor should have the possibility to delete wrong application in their authority level, however prohibited the hard delete for further audit purpose.

4. In practice we realized that employees are struggling to apply for sick leave due to the mandatory attachment of the proof document, it should be possible to add it immediately or later once the document is available.

5. In practice some use cases showed that it would be wise to record past leaves or leave that could be applied the date before current time, for example if an accident happens in a situation where the employee in unable to alert for a few days, then when possible he should be able to apply even via the admin or the hr! It must be a way to handle such situations.

6. Attached supporting documents are not shown to the line management, if an employee apply and submit with attachment, the assessor as well as any other relevant authority should access that attachment.

7. The dashboard not only looks very primitive, it breaks in some screens, so it needs an improvement.

8. Talking about the improvement, all existing functionalities should be kept intact unless they're failing to deliver the expected output, then they should be fixed as bugs rather than restructuring.

9. Without touching the core features, an upgrade of the framework to use the current version of Laravel, as well as php 8.4 version.

10. For instance keep using the current architecture, however a planned refactoring to separate the backend and the frontend, with future mobile app such as android and many more development insight.

11. The system notification still a big drop down point of the application, automated well formatted pdf weekly and monthly reports should be sent to the relevant authority recorded email. The managing partner as well as the HR should receive all reports. Assessors should be alerted (in app notification and email notification) each time there is a new application, assessor should as well receive emails of weekly and monthly reports scoped to their respective departments.

12. Create relevant with modern appearance pdf report templates (daily, weekly, monthly, quarterly, semestrial, and annual) that should be sent to relevant authorities.
