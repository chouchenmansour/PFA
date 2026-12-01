from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Inches, Pt, RGBColor


ROOT = Path(r"C:\xampp\htdocs\pfa-main")
DESKTOP = Path(r"C:\Users\Mansour Ch\Desktop")
OUT = ROOT / "build" / "reports"
OUT.mkdir(parents=True, exist_ok=True)

FUNCTIONAL_DIR = ROOT / "build" / "test-screenshots" / "functional"
UNIT_DIR = ROOT / "build" / "test-screenshots" / "unit"
COVERAGE_IMG = ROOT / "build" / "test-screenshots" / "coverage" / "COV-01_coverage_html_summary.png"
USER_SCREEN_DIR = DESKTOP / "test"


COLORS = {
    "blue": "2E74B5",
    "dark_blue": "1F4D78",
    "light_blue": "E8EEF5",
    "light_gray": "F2F4F7",
    "green": "166534",
    "red": "9B1C1C",
    "border": "B7C9DD",
}


PVT_SCENARIOS = [
    {
        "id": "PVT-TU-01",
        "title": "Authentification et gestion des utilisateurs",
        "objective": "Vérifier que la connexion, la création de médecin, la recherche et les statistiques utilisateurs respectent les règles métier.",
        "precondition": "La base de test sahtek_unit_test est recréée automatiquement avec un patient, deux médecins et un administrateur.",
        "steps": [
            "Exécuter la classe AuthAndUserTest.",
            "Tester la connexion réussie, le mauvais mot de passe et l'email inexistant.",
            "Tester l'ajout d'un médecin avec email nouveau puis avec email dupliqué.",
            "Contrôler la recherche utilisateurs, les statistiques et les listes de rendez-vous.",
        ],
        "expected": "Les fonctions retournent les données attendues, refusent les identifiants invalides et empêchent l'utilisation d'un email déjà existant.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TU-02",
        "title": "Inscription et profil patient",
        "objective": "Vérifier les opérations métier du modèle Patient.",
        "precondition": "Un patient valide existe dans la base de test.",
        "steps": [
            "Créer un patient avec Patient::register.",
            "Contrôler la récupération par identifiant et par email.",
            "Modifier le nom et le téléphone du profil.",
            "Changer le mot de passe avec ancien mot de passe correct puis incorrect.",
        ],
        "expected": "Le mot de passe est hashé, les getters retournent les bonnes données, le profil est mis à jour et l'ancien mot de passe incorrect déclenche une exception.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TU-03",
        "title": "Disponibilités médicales",
        "objective": "Valider la création, l'existence, la liste et la suppression des créneaux de disponibilité.",
        "precondition": "Un médecin approuvé dispose déjà de créneaux futurs.",
        "steps": [
            "Créer une disponibilité future.",
            "Vérifier son existence.",
            "Lister les disponibilités du médecin.",
            "Supprimer le créneau par le bon médecin puis tenter une suppression par un autre médecin.",
        ],
        "expected": "Le créneau est créé puis supprimé uniquement par le médecin autorisé; une suppression hors propriétaire ne retire pas la donnée.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TU-04",
        "title": "Rendez-vous et conflits horaires",
        "objective": "Vérifier que le système identifie correctement les créneaux occupés ou disponibles.",
        "precondition": "Un rendez-vous actif et un rendez-vous annulé existent dans la base de test.",
        "steps": [
            "Tester un créneau avec rendez-vous VALIDE.",
            "Tester un créneau libre sur la même journée.",
            "Tester un créneau dont le rendez-vous est ANNULE.",
        ],
        "expected": "Un rendez-vous actif bloque le créneau; un créneau libre ou annulé reste disponible.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TU-05",
        "title": "Notifications patient",
        "objective": "Vérifier la génération des notifications liées aux rendez-vous.",
        "precondition": "Un patient existe dans la base de test.",
        "steps": [
            "Appeler Notification::genererNotification.",
            "Lire la dernière notification insérée.",
            "Vérifier le destinataire, le type et l'état de lecture.",
        ],
        "expected": "La notification est créée pour le bon patient avec lu = 0 et un type conforme.",
        "priority": "2 - Importante",
    },
    {
        "id": "PVT-TU-06",
        "title": "Espace médecin",
        "objective": "Vérifier les informations du médecin et la récupération des prochains rendez-vous.",
        "precondition": "Un médecin cardiologue et un rendez-vous futur existent.",
        "steps": [
            "Récupérer les informations du médecin.",
            "Contrôler son hôpital, sa spécialité et son rôle.",
            "Lister ses prochains rendez-vous.",
        ],
        "expected": "Les informations médecin sont cohérentes et seuls les rendez-vous futurs actifs sont retournés.",
        "priority": "2 - Importante",
    },
    {
        "id": "PVT-TF-01",
        "title": "Connexion patient",
        "objective": "Vérifier l'accès à l'espace patient avec un compte valide.",
        "precondition": "Le compte functional.patient@sahtek.test existe et Apache/MySQL sont démarrés.",
        "steps": ["Ouvrir login.php.", "Saisir l'email patient et le mot de passe.", "Valider le formulaire."],
        "expected": "L'utilisateur est redirigé vers patient_dashboard.php.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TF-02",
        "title": "Refus de connexion avec mot de passe incorrect",
        "objective": "Vérifier la gestion des erreurs d'authentification.",
        "precondition": "La page login.php est accessible.",
        "steps": ["Saisir un email existant.", "Saisir un mot de passe invalide.", "Valider le formulaire."],
        "expected": "Le système affiche un message d'erreur et ne crée pas de session valide.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TF-03",
        "title": "Routage par rôle",
        "objective": "Vérifier que chaque rôle accède au tableau de bord approprié.",
        "precondition": "Les comptes admin, médecin approuvé et secrétaire existent.",
        "steps": ["Se connecter avec chaque compte.", "Observer la page de redirection.", "Vérifier l'accès au dashboard correspondant."],
        "expected": "Admin, médecin et secrétaire sont dirigés vers leurs espaces respectifs.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TF-04",
        "title": "Blocage d'un médecin en attente",
        "objective": "Vérifier qu'un médecin non validé ne peut pas accéder à son dashboard.",
        "precondition": "Un compte médecin PENDING et actif = 0 existe.",
        "steps": ["Ouvrir login.php.", "Saisir les identifiants du médecin en attente.", "Valider la connexion."],
        "expected": "Le système refuse la connexion et affiche un message d'attente ou de désactivation.",
        "priority": "1 - Critique",
    },
    {
        "id": "PVT-TF-05",
        "title": "Formulaire d'inscription patient",
        "objective": "Vérifier que la page d'inscription est accessible et prête à recevoir les données utilisateur.",
        "precondition": "Apache et MySQL sont démarrés.",
        "steps": ["Ouvrir register.php.", "Vérifier les champs nom, email, téléphone, mot de passe.", "Vérifier la sélection Patient/Médecin."],
        "expected": "Le formulaire est affiché correctement et sépare le parcours patient du parcours médecin.",
        "priority": "2 - Importante",
    },
]


FINAL_TESTS = [
    ("TU-01", "Authentification réussie", "Connexion avec email et mot de passe corrects.", "L'utilisateur patient est retourné avec le rôle PATIENT.", "PASS", "AuthAndUserTest.php"),
    ("TU-02", "Mot de passe incorrect", "Connexion avec email existant et mot de passe invalide.", "La fonction retourne false.", "PASS", "AuthAndUserTest.php"),
    ("TU-03", "Email inconnu", "Connexion avec email absent de la base.", "La fonction retourne false.", "PASS", "AuthAndUserTest.php"),
    ("TU-04", "Ajout médecin", "Création d'un médecin avec email nouveau.", "Le médecin est inséré avec rôle MEDECIN et mot de passe hashé.", "PASS", "AuthAndUserTest.php"),
    ("TU-05", "Email médecin dupliqué", "Création d'un médecin avec email déjà existant.", "Le système retourne email_exists.", "PASS", "AuthAndUserTest.php"),
    ("TU-06", "Recherche et statistiques", "Recherche utilisateur et calcul des compteurs.", "Les résultats et compteurs correspondent aux données de test.", "PASS", "AuthAndUserTest.php"),
    ("TU-07", "Inscription patient", "Création d'un patient et vérification du hash.", "Le mot de passe n'est pas stocké en clair.", "PASS", "AuthAndUserTest.php"),
    ("TU-08", "Mise à jour profil patient", "Modification du nom et du téléphone.", "Les données sont modifiées en base.", "PASS", "AuthAndUserTest.php"),
    ("TU-09", "Changement mot de passe", "Ancien mot de passe correct puis incorrect.", "Le changement réussit, puis l'erreur attendue est levée.", "PASS", "AuthAndUserTest.php"),
    ("TU-10", "Disponibilités", "Création, existence, liste et suppression.", "Le créneau est géré correctement.", "PASS", "MedicalWorkflowTest.php"),
    ("TU-11", "Suppression non autorisée", "Un autre médecin tente de supprimer le créneau.", "Le créneau reste présent.", "PASS", "MedicalWorkflowTest.php"),
    ("TU-12", "Conflits de rendez-vous", "Créneau occupé, libre et annulé.", "Seul le rendez-vous actif bloque le créneau.", "PASS", "MedicalWorkflowTest.php"),
    ("TU-13", "Notification", "Création d'une notification patient.", "La notification est créée avec lu = 0.", "PASS", "MedicalWorkflowTest.php"),
    ("TU-14", "Espace médecin", "Lecture des informations et prochains rendez-vous.", "Les informations et rendez-vous actifs sont corrects.", "PASS", "MedicalWorkflowTest.php"),
    ("TF-01", "Page de connexion", "Ouverture de login.php.", "La page de connexion Sahtek est affichée.", "PASS", "FT-01_login_page.png"),
    ("TF-02", "Erreur de connexion", "Mot de passe incorrect.", "Message d'erreur affiché, pas d'accès au dashboard.", "PASS", "FT-02_login_wrong_password.png"),
    ("TF-03", "Dashboard patient", "Connexion avec compte patient.", "Redirection vers l'espace patient.", "PASS", "FT-03_patient_dashboard.png"),
    ("TF-04", "Formulaire inscription", "Ouverture de register.php.", "Le formulaire patient/médecin est affiché.", "PASS", "FT-04_register_patient_form.png"),
    ("TF-05", "Dashboard admin", "Connexion avec compte admin.", "Redirection vers l'espace administrateur.", "PASS", "FT-05_admin_dashboard.png"),
    ("TF-06", "Dashboard médecin", "Connexion avec médecin approuvé.", "Redirection vers l'espace médecin.", "PASS", "FT-06_doctor_dashboard.png"),
    ("TF-07", "Dashboard secrétaire", "Connexion avec secrétaire.", "Redirection vers l'espace secrétaire.", "PASS", "FT-07_secretary_dashboard.png"),
    ("TF-08", "Médecin en attente", "Connexion avec médecin non validé.", "Accès refusé par les règles de validation.", "PASS", "FT-08_pending_doctor_blocked.png"),
]


FIGURES = [
    ("Figure 1 - Exécution AuthAndUserTest : 13 tests et 39 assertions réussis", USER_SCREEN_DIR / "Capture d'écran 2026-05-21 185051.png"),
    ("Figure 2 - Exécution MedicalWorkflowTest : 5 tests et 21 assertions réussis", USER_SCREEN_DIR / "medical.png"),
    ("Figure 3 - Rapport de couverture PHPUnit/PCOV", COVERAGE_IMG),
    ("Figure 4 - Page de connexion Sahtek", FUNCTIONAL_DIR / "FT-01_login_page.png"),
    ("Figure 5 - Erreur mot de passe incorrect", FUNCTIONAL_DIR / "FT-02_login_wrong_password.png"),
    ("Figure 6 - Tableau de bord patient", FUNCTIONAL_DIR / "FT-03_patient_dashboard.png"),
    ("Figure 7 - Formulaire d'inscription", FUNCTIONAL_DIR / "FT-04_register_patient_form.png"),
    ("Figure 8 - Tableau de bord administrateur", FUNCTIONAL_DIR / "FT-05_admin_dashboard.png"),
    ("Figure 9 - Tableau de bord médecin", FUNCTIONAL_DIR / "FT-06_doctor_dashboard.png"),
    ("Figure 10 - Tableau de bord secrétaire", FUNCTIONAL_DIR / "FT-07_secretary_dashboard.png"),
    ("Figure 11 - Blocage du médecin en attente", FUNCTIONAL_DIR / "FT-08_pending_doctor_blocked.png"),
]


def set_cell_shading(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = tc_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        tc_pr.append(shd)
    shd.set(qn("w:fill"), fill)


def set_cell_text(cell, text, bold=False, color=None):
    cell.text = ""
    p = cell.paragraphs[0]
    p.paragraph_format.space_after = Pt(0)
    run = p.add_run(str(text))
    run.font.name = "Calibri"
    run.font.size = Pt(9.5)
    run.bold = bold
    if color:
        run.font.color.rgb = RGBColor.from_string(color)
    cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER


def add_table(doc, headers, rows, widths_cm):
    table = doc.add_table(rows=1, cols=len(headers))
    table.style = "Table Grid"
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    for i, header in enumerate(headers):
        set_cell_text(table.rows[0].cells[i], header, True)
        set_cell_shading(table.rows[0].cells[i], COLORS["light_blue"])
        table.rows[0].cells[i].width = Cm(widths_cm[i])
    for row in rows:
        cells = table.add_row().cells
        for i, value in enumerate(row):
            set_cell_text(cells[i], value)
            cells[i].width = Cm(widths_cm[i])
    doc.add_paragraph()
    return table


def configure_doc(doc, title):
    section = doc.sections[0]
    section.top_margin = Inches(1)
    section.bottom_margin = Inches(1)
    section.left_margin = Inches(1)
    section.right_margin = Inches(1)
    section.header_distance = Inches(0.49)
    section.footer_distance = Inches(0.49)

    styles = doc.styles
    normal = styles["Normal"]
    normal.font.name = "Calibri"
    normal.font.size = Pt(11)
    normal.paragraph_format.space_after = Pt(6)
    normal.paragraph_format.line_spacing = 1.10

    for name, size, color, before, after in [
        ("Heading 1", 16, COLORS["blue"], 16, 8),
        ("Heading 2", 13, COLORS["blue"], 12, 6),
        ("Heading 3", 12, COLORS["dark_blue"], 8, 4),
    ]:
        style = styles[name]
        style.font.name = "Calibri"
        style.font.size = Pt(size)
        style.font.color.rgb = RGBColor.from_string(color)
        style.font.bold = True
        style.paragraph_format.space_before = Pt(before)
        style.paragraph_format.space_after = Pt(after)

    header = section.header.paragraphs[0]
    header.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    run = header.add_run(title)
    run.font.size = Pt(9)
    run.font.color.rgb = RGBColor.from_string("666666")

    footer = section.footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = footer.add_run("Projet Sahtek - Tests et validation")
    r.font.size = Pt(9)
    r.font.color.rgb = RGBColor.from_string("666666")


def add_title_page(doc, main_title, subtitle):
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_after = Pt(18)
    run = p.add_run(main_title)
    run.font.name = "Calibri"
    run.font.size = Pt(22)
    run.font.bold = True
    run.font.color.rgb = RGBColor.from_string(COLORS["dark_blue"])

    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p.add_run(subtitle)
    r.font.size = Pt(13)
    r.font.color.rgb = RGBColor.from_string("444444")

    doc.add_paragraph()
    rows = [
        ("Projet", "Sahtek - plateforme médicale web"),
        ("Environnement", "Windows, XAMPP, Apache, PHP 8.2, MySQL/MariaDB, PHPUnit 11.5"),
        ("Période d'exécution", "Mai 2026"),
        ("Objectif", "Valider les fonctionnalités critiques et démontrer une couverture supérieure à 80 %."),
    ]
    add_table(doc, ["Élément", "Valeur"], rows, [4.2, 11.4])
    doc.add_page_break()


def add_bullet(doc, text):
    p = doc.add_paragraph(style="List Bullet")
    p.paragraph_format.space_after = Pt(3)
    p.add_run(text)


def add_numbered(doc, items):
    for item in items:
        p = doc.add_paragraph(style="List Number")
        p.paragraph_format.space_after = Pt(3)
        p.add_run(item)


def add_status_run(paragraph, status):
    paragraph.add_run("Statut : ").bold = True
    run = paragraph.add_run(status)
    run.bold = True
    run.font.color.rgb = RGBColor.from_string(COLORS["green"] if status == "PASS" else COLORS["red"])


def add_scenario_section(doc, scenario, final=False):
    doc.add_heading(f"{scenario['id']} - {scenario['title']}", level=2)
    p = doc.add_paragraph()
    p.add_run("Objectif : ").bold = True
    p.add_run(scenario["objective"])
    p = doc.add_paragraph()
    p.add_run("Précondition : ").bold = True
    p.add_run(scenario["precondition"])
    doc.add_paragraph("Étapes :", style=None).runs[0].bold = True
    add_numbered(doc, scenario["steps"])
    p = doc.add_paragraph()
    p.add_run("Résultat attendu : ").bold = True
    p.add_run(scenario["expected"])
    p = doc.add_paragraph()
    p.add_run("Priorité : ").bold = True
    p.add_run(scenario["priority"])


def add_picture_with_caption(doc, caption, image_path, width_cm=15.4):
    image_path = Path(image_path)
    if not image_path.exists():
        p = doc.add_paragraph()
        p.add_run(caption + " : capture introuvable").bold = True
        return
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = p.add_run()
    run.add_picture(str(image_path), width=Cm(width_cm))
    c = doc.add_paragraph(caption)
    c.alignment = WD_ALIGN_PARAGRAPH.CENTER
    c.paragraph_format.space_after = Pt(12)
    for run in c.runs:
        run.font.size = Pt(9)
        run.italic = True
        run.font.color.rgb = RGBColor.from_string("555555")


def build_pvt():
    doc = Document()
    configure_doc(doc, "Plan de Validation des Tests - Sahtek")
    add_title_page(doc, "Plan de Validation des Tests (PVT)", "Projet Sahtek - Partie tests unitaires et fonctionnels")

    doc.add_heading("Résumé exécutif", level=1)
    doc.add_paragraph(
        "Ce document présente la partie PVT relative aux tests du projet Sahtek. "
        "L'objectif est de définir les scénarios de validation permettant de vérifier les modules critiques : "
        "authentification, gestion des utilisateurs, inscription patient, espace médecin, disponibilités, rendez-vous, notifications et accès par rôle."
    )

    doc.add_heading("1 Objectifs du test", level=1)
    for item in [
        "Vérifier la conformité des fonctions métier avec les exigences du projet.",
        "Détecter les erreurs liées aux sessions, rôles, mots de passe, rendez-vous et disponibilités.",
        "Contrôler les cas limites : mauvais mot de passe, email dupliqué, médecin non autorisé, rendez-vous annulé.",
        "Garantir une couverture automatisée supérieure à 80 % sur le périmètre testé.",
        "Produire des preuves de test exploitables dans le rapport final.",
    ]:
        add_bullet(doc, item)

    doc.add_heading("2 Portée des tests", level=1)
    doc.add_heading("2.1 Fonctionnalités incluses", level=2)
    for item in [
        "Authentification : connexion valide, mot de passe incorrect, email inconnu.",
        "Gestion utilisateurs : ajout médecin, email dupliqué, recherche, statistiques.",
        "Patient : inscription, récupération du profil, mise à jour, changement de mot de passe.",
        "Disponibilités : création, existence, liste et suppression contrôlée.",
        "Rendez-vous : détection des conflits horaires et comportement des rendez-vous annulés.",
        "Notifications : génération d'une notification non lue.",
        "Rôles fonctionnels : patient, admin, médecin, secrétaire et médecin en attente.",
    ]:
        add_bullet(doc, item)

    doc.add_heading("2.2 Fonctionnalités exclues", level=2)
    for item in [
        "Tests de charge avec JMeter non inclus dans cette campagne.",
        "Tests de sécurité automatisés type OWASP ZAP ou SQLMap non inclus ici.",
        "Tests de compatibilité multi-navigateurs non réalisés.",
    ]:
        add_bullet(doc, item)

    doc.add_heading("3 Environnement et outils", level=1)
    rows = [
        ("Serveur local", "XAMPP avec Apache et PHP 8.2"),
        ("Base de données", "MySQL/MariaDB, base dédiée sahtek_unit_test pour PHPUnit"),
        ("Framework de test", "PHPUnit 11.5"),
        ("Couverture", "PCOV 1.0.11"),
        ("Navigateurs", "Tests fonctionnels exécutés via navigateur local"),
        ("Preuves", "Captures PNG organisées dans build/test-screenshots"),
    ]
    add_table(doc, ["Élément", "Description"], rows, [4.2, 11.4])

    doc.add_heading("4 Stratégie et scénarios de test", level=1)
    doc.add_paragraph(
        "La stratégie combine des tests unitaires automatisés, qui valident directement les fonctions et modèles PHP, "
        "et des tests fonctionnels, qui vérifient les parcours visibles dans l'application web."
    )
    for scenario in PVT_SCENARIOS:
        add_scenario_section(doc, scenario)

    doc.add_heading("5 Jeux d'essai", level=1)
    rows = [
        ("Jeu 1", "Patient valide", "functional.patient@sahtek.test / Test12345", "Connexion patient réussie"),
        ("Jeu 2", "Mot de passe incorrect", "functional.patient@sahtek.test / mauvais mot de passe", "Message d'erreur"),
        ("Jeu 3", "Admin local", "functional.admin@sahtek.test / Test12345", "Accès dashboard admin"),
        ("Jeu 4", "Médecin approuvé", "functional.doctor@sahtek.test / Test12345", "Accès dashboard médecin"),
        ("Jeu 5", "Secrétaire", "functional.secretary@sahtek.test / Test12345", "Accès dashboard secrétaire"),
        ("Jeu 6", "Médecin en attente", "functional.pending.doctor@sahtek.test / Test12345", "Connexion refusée"),
    ]
    add_table(doc, ["Jeu", "Profil", "Données", "Résultat attendu"], rows, [2.0, 3.2, 5.3, 5.1])

    doc.add_heading("6 Critères de validation", level=1)
    for item in [
        "Un test est validé si toutes les assertions PHPUnit passent sans erreur.",
        "Un scénario fonctionnel est validé si la page attendue ou le message attendu apparaît.",
        "Le taux de couverture attendu est supérieur ou égal à 80 %.",
        "Les captures doivent être conservées comme preuves dans l'annexe du rapport final.",
    ]:
        add_bullet(doc, item)

    path = OUT / "Sahtek_PVT_Tests.docx"
    doc.save(path)
    return path


def build_final():
    doc = Document()
    configure_doc(doc, "Rapport Final de Validation des Tests - Sahtek")
    add_title_page(doc, "Rapport Final de Validation des Tests", "Projet Sahtek - Résultats des tests unitaires et fonctionnels")

    doc.add_heading("1 Introduction", level=1)
    doc.add_paragraph(
        "Ce document présente l'exécution et les résultats réels des tests définis dans le PVT du projet Sahtek. "
        "La campagne couvre les tests unitaires automatisés avec PHPUnit ainsi que des tests fonctionnels exécutés sur l'application locale."
    )

    doc.add_heading("2 Méthodologie d'exécution des tests", level=1)
    doc.add_heading("2.1 Environnement de test", level=2)
    for item in [
        "Poste local Windows avec XAMPP.",
        "Application déployée dans C:\\xampp\\htdocs\\pfa-main.",
        "Serveur Apache/PHP 8.2 et base MySQL/MariaDB locale.",
        "Base de tests unitaires isolée : sahtek_unit_test.",
    ]:
        add_bullet(doc, item)

    doc.add_heading("2.2 Outils utilisés", level=2)
    for item in [
        "PHPUnit 11.5.55 pour l'exécution des tests unitaires.",
        "PCOV 1.0.11 pour la mesure de couverture.",
        "Navigateur local pour les tests fonctionnels.",
        "Captures PNG pour la preuve d'exécution.",
    ]:
        add_bullet(doc, item)

    doc.add_heading("2.3 Approche d'exécution", level=2)
    doc.add_paragraph(
        "Les tests unitaires ont été exécutés en deux classes principales : AuthAndUserTest et MedicalWorkflowTest. "
        "Les tests fonctionnels ont été réalisés sur les pages login.php, register.php et les dashboards des rôles patient, administrateur, médecin et secrétaire."
    )

    doc.add_heading("3 Rappel des objectifs de test", level=1)
    for item in [
        "Vérifier la stabilité de l'authentification et du routage par rôle.",
        "Vérifier la robustesse des modèles Patient, Médecin, Disponibilité, Rendez-vous et Notification.",
        "S'assurer que les cas d'erreur sont bien traités.",
        "Obtenir une couverture de code supérieure à 80 %.",
    ]:
        add_bullet(doc, item)

    doc.add_heading("4 Résultats détaillés des tests", level=1)
    doc.add_heading("4.1 Tests unitaires", level=2)
    for tid, title, scenario, expected, status, code in FINAL_TESTS[:14]:
        doc.add_heading(f"{tid} - {title}", level=3)
        p = doc.add_paragraph()
        p.add_run("Scénario : ").bold = True
        p.add_run(scenario)
        p = doc.add_paragraph()
        p.add_run("Résultat attendu : ").bold = True
        p.add_run(expected)
        p = doc.add_paragraph()
        p.add_run("Résultat obtenu : ").bold = True
        p.add_run("Succès, le comportement observé correspond au résultat attendu.")
        p = doc.add_paragraph()
        p.add_run("Code concerné : ").bold = True
        p.add_run(code)
        p = doc.add_paragraph()
        add_status_run(p, status)

    doc.add_heading("4.2 Tests fonctionnels", level=2)
    for tid, title, scenario, expected, status, code in FINAL_TESTS[14:]:
        doc.add_heading(f"{tid} - {title}", level=3)
        p = doc.add_paragraph()
        p.add_run("Scénario : ").bold = True
        p.add_run(scenario)
        p = doc.add_paragraph()
        p.add_run("Résultat attendu : ").bold = True
        p.add_run(expected)
        p = doc.add_paragraph()
        p.add_run("Résultat obtenu : ").bold = True
        p.add_run("Succès, la capture associée confirme l'affichage ou le comportement attendu.")
        p = doc.add_paragraph()
        p.add_run("Capture associée : ").bold = True
        p.add_run(code)
        p = doc.add_paragraph()
        add_status_run(p, status)

    doc.add_heading("5 Métriques qualité globales", level=1)
    rows = [
        ("Tests unitaires", "18", "18", "0", "100 %"),
        ("Assertions PHPUnit", "60", "60", "0", "100 %"),
        ("Tests fonctionnels avec captures", "8", "8", "0", "100 %"),
        ("Couverture lignes", "183 lignes", "178 couvertes", "5 non couvertes", "97,27 %"),
        ("Couverture méthodes", "24 méthodes", "22 couvertes", "2 non couvertes", "91,67 %"),
        ("Couverture classes", "7 classes", "6 couvertes", "1 partielle", "85,71 %"),
    ]
    add_table(doc, ["Axe", "Total", "PASS/Couvert", "FAIL/Non couvert", "Taux"], rows, [4.0, 2.6, 3.2, 3.2, 2.6])

    doc.add_heading("6 Synthèse et recommandations", level=1)
    doc.add_heading("6.1 Bilan global", level=2)
    doc.add_paragraph(
        "La campagne de test est concluante. Les modules principaux de Sahtek ont été vérifiés avec succès : "
        "authentification, gestion des utilisateurs, profil patient, disponibilités, rendez-vous, notifications et accès aux tableaux de bord par rôle. "
        "La couverture de lignes atteint 97,27 %, ce qui dépasse largement l'objectif minimal de 80 %."
    )
    doc.add_heading("6.2 Recommandations", level=2)
    for item in [
        "Conserver la base sahtek_unit_test pour éviter de modifier les données réelles pendant les tests.",
        "Relancer composer test:coverage après chaque modification importante.",
        "Ajouter progressivement des tests pour les vues complexes admin_dashboard.php et secretaire_dashboard.php.",
        "Compléter la campagne par des tests de sécurité et de performance si le rapport final global l'exige.",
    ]:
        add_bullet(doc, item)

    doc.add_heading("7 Conclusion", level=1)
    doc.add_paragraph(
        "Les tests réalisés confirment que les fonctionnalités critiques du projet Sahtek sont stables dans l'environnement local. "
        "Les résultats obtenus, les captures d'écran et le rapport de couverture peuvent être intégrés directement dans le rapport final de validation."
    )

    doc.add_page_break()
    doc.add_heading("Annexe A - Captures et preuves d'exécution", level=1)
    for caption, path in FIGURES:
        add_picture_with_caption(doc, caption, path, 15.2)

    doc.add_heading("Annexe B - Captures unitaires détaillées", level=1)
    unit_files = sorted(UNIT_DIR.glob("UT-*.png"))
    for idx, path in enumerate(unit_files, 1):
        caption = f"Figure B.{idx} - Preuve unitaire : {path.stem}"
        add_picture_with_caption(doc, caption, path, 15.2)
        if idx % 2 == 0 and idx != len(unit_files):
            doc.add_page_break()

    path = OUT / "Sahtek_Rapport_Final_Tests.docx"
    doc.save(path)
    return path


if __name__ == "__main__":
    pvt = build_pvt()
    final = build_final()
    print(pvt)
    print(final)
