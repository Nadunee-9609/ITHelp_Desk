# IT Help Desk System

An IT Help Desk ticketing and support management web application.

## Tech Stack
- **Backend:** PHP 8+ (PDO, Bcrypt password encryption, session management)
- **Database:** MySQL
- **Frontend:** Pure HTML5, CSS3, Vanilla JavaScript, and Bootstrap 5

## Project Structure
```text
helpdesk/
├── index.php                  (entry point, redirects to login/dashboard)
├── assets/
│   ├── css/
│   │   └── style.css          (custom styling tokens and layouts)
│   ├── js/
│   │   ├── validation.js      (form validation)
│   │   └── main.js            (table filter, attachment helpers)
│   ├── img/                   (logo, illustrations)
│   └── vendor/
│       └── bootstrap/         (local Bootstrap distribution)
├── config/
│   └── db.php                 (database connection via PDO)
├── includes/
│   ├── header.php             (shared top bar and sidebar navigation)
│   ├── footer.php             (shared scripts and closing tags)
│   └── auth_check.php         (session guard for protected routes)
├── auth/
│   ├── login.php              (user login)
│   ├── register.php           (account registration)
│   └── logout.php             (session termination)
├── dashboard/
│   └── index.php              (ticket metrics summary and activity feed)
├── tickets/
│   ├── create.php             (submit new support tickets)
│   ├── list.php               (browse all tickets)
│   ├── view.php               (ticket details view)
│   ├── edit.php               (edit ticket properties)
│   └── delete.php             (remove ticket)
├── categories/
│   └── index.php              (category management)
├── uploads/                   (ticket attachments)
├── database/
│   └── helpdesk_db.sql        (database schema and seed data)
├── .gitignore
└── README.md
```

## Installation
1. Clone the repository into your web server directory (e.g. `c:/xampp/htdocs/ITHelp_Desk`).
2. Start Apache and MySQL in XAMPP.
3. Import `database/helpdesk_db.sql` into MySQL.
4. Verify connection credentials in `config/db.php`.
5. Access `http://localhost/ITHelp_Desk/` in your browser.

To add the Engineer role to an existing installation, run
`database/add_engineer_role.sql` against MySQL. Admins can then create Engineer
accounts in User Management; Engineers sign in from the login page and cannot
register their own accounts. Run `database/add_engineer_designation.sql` as well
to enable Engineer designations on an existing database. Existing installations
without a notifications table should also run
`database/add_ticket_notifications.sql`. Run
`database/add_ticket_assignment_owner.sql` to track which IT Staff member
assigned each ticket. Run `database/add_comment_attachment.sql` to enable file
attachments on ticket comments.