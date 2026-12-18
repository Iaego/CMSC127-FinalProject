# Vicentenium Hotel
> Hosted on [InfinityFree](https://www.infinityfree.com/) and is accessible via this [link](https://vicenteniumhotel.freehosting.dev/index.php)
## Local Hosting
- Requires a Database Management Software e.g., [XAMPP](https://en.wikipedia.org/wiki/XAMPP).
- Initialize the database with `hotel_db.sql`.
    - this creates the tables and populates them for use in the website e.g., rooms, addons, etc.
- Update `conn.php` if needed.

## Website Files
Pages and backend-scripts are located in the root folder. Client-side files for styling and scripting are located in their respective folders.


### Pages
> Main entry point is `index.php`
- `about.php`
- `admin.php`
- `booking.php`
- `contact.php`
- `gallery.php`
- `index.php`
- `recovery.php`
- `reviews.php`
- `rooms.php`

### Backend-scripts
- `admin_actions.php`
- `auth.php`
- `conn.php`
- `login.php`
- `logout.php`
- `process.php`
- `recovery_action.php`

### Styling, client-side scripts, and assets
> Uses [Bootstrap](https://getbootstrap.com/)
- `css/style.css`
- `images/`
- `js/script.js`
- `vendor/`

### Miscellaneous
> `sample_data.sql` populates the database with bookings; used for testing
- `DatabaseNotes.md`
- `ER Diagram.png`
- `sample_data.sql`