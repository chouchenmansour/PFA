# Sahtek - Public Healthcare Management Platform

Sahtek is a multi-tenant medical management platform designed specifically for the Tunisian public hospital network. It centralizes patient triage, appointment scheduling, and hospital resource management while ensuring strict data isolation between different medical institutions.

## Core Functionality

The platform operates on a hierarchical, multi-tenant architecture. Each hospital functions as its own isolated environment within the global system. The functionality is divided by user roles to create a seamless operational workflow:

* **Super Admin:** Has global oversight of the platform. Responsible for registering new hospitals into the system and assigning their respective Local Admins.
* **Hospital Admin:** Operates locally. Responsible for managing the internal staff (Doctors and Secretaries) assigned to their specific hospital. They are also responsible for broadcasting real-time operational alerts and news (actualités), such as equipment failures or health campaigns, to their hospital's network.
* **Secretary:** Acts as the central operational hub for the hospital. Secretaries manage doctor availability schedules and validate or reject patient appointment requests.
* **Doctor:** Utilizes a streamlined, read-only dashboard to view their confirmed daily clinical schedule and monitor patient queues, including emergency priority flags.
* **Patient:** Accesses a comprehensive portal to evaluate symptoms via an AI triage assistant, search for specialists across the public sector, book appointments, and track their healthcare journey through an interactive timeline. Patients also receive real-time alerts from the hospitals they are interacting with.

## Technical Stack

* **Backend:** Native PHP 8.x
* **Database:** MySQL (Secured via PDO)
* **Frontend:** HTML5, CSS3, Vanilla JavaScript
* **UI/UX:** Bootstrap 5, Custom CSS (Glassmorphism design system, organic animations)
* **AI Integration:** Google Gemini API (Flash 1.5) for symptom evaluation

## Installation & Setup

1.  **Clone the repository:**
    ```bash
    git clone [https://github.com/yourusername/sahtek.git](https://github.com/yourusername/sahtek.git)
    cd sahtek
    ```

2.  **Environment Setup:**
    Move the project folder into your local web server directory (`htdocs` for XAMPP, or `www` for WAMP).

3.  **Database Configuration:**
    * Create a new MySQL database named `sahtek_db`.
    * Update the connection credentials in `config/database.php` to match your local environment.
    * The application includes an auto-schema generation script that will build the necessary tables upon first launch.

4.  **Launch:**
    Navigate to `http://localhost/sahtek/view/dashboard.php` in your browser.

## Author

**Amin**
Software Engineering Student
