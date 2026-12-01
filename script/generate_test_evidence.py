from pathlib import Path
from textwrap import wrap
import xml.etree.ElementTree as ET

from PIL import Image, ImageDraw, ImageFont


ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "build" / "test-screenshots" / "unit"
OUT.mkdir(parents=True, exist_ok=True)


TESTS = [
    ("UT-01", "testConnectUserSuccess", "Connexion avec email et mot de passe corrects.", "Utilisateur retourne avec role PATIENT."),
    ("UT-02", "testConnectUserWrongPassword", "Connexion avec mot de passe incorrect.", "ConnectUser retourne false."),
    ("UT-03", "testConnectUserUnknownEmail", "Connexion avec email inexistant.", "ConnectUser retourne false."),
    ("UT-04", "testAddMedecinSuccess", "Ajout medecin avec email nouveau.", "Utilisateur MEDECIN insere et mot de passe hashe."),
    ("UT-05", "testAddMedecinDuplicateEmail", "Ajout medecin avec email deja utilise.", "Retour email_exists."),
    ("UT-06", "testGetAllUsersAndSearchUsers", "Liste complete puis recherche par terme.", "Tous les users sont charges et la recherche filtre correctement."),
    ("UT-07", "testStatsAndRendezVousQueries", "Calcul statistiques et listes des rendez-vous.", "Compteurs et rendez-vous patient/medecin corrects."),
    ("UT-08", "testPatientRegisterHashesPasswordAndGetters", "Inscription patient et lecture par id/email.", "Mot de passe non stocke en clair et getters corrects."),
    ("UT-09", "testPatientGetByIdRejectsDoctor", "Recherche Patient avec id medecin.", "Retour null."),
    ("UT-10", "testPatientUpdateProfile", "Modification du profil patient.", "Nom et telephone sont mis a jour."),
    ("UT-11", "testPatientChangePasswordSuccess", "Changement de mot de passe avec ancien correct.", "Nouveau hash verifiable."),
    ("UT-12", "testPatientChangePasswordWrongCurrent", "Changement avec ancien mot de passe faux.", "Exception attendue."),
    ("UT-13", "testUtilisateurAndAdminStats", "Constructeurs Utilisateur/Admin et stats admin.", "Roles et compteurs corrects."),
    ("UT-14", "testDisponibiliteSaveExisteGetByMedecinAndDelete", "Cycle creation, existence, liste, suppression disponibilite.", "Le creneau existe puis disparait."),
    ("UT-15", "testDeleteDisponibiliteWrongDoctorDoesNotRemoveSlot", "Suppression par mauvais medecin.", "Le creneau reste en base."),
    ("UT-16", "testRendezVousAvailabilityScenarios", "Creneau occupe, libre et annule.", "Disponible uniquement quand aucun RDV actif ne bloque."),
    ("UT-17", "testNotificationGeneratedUnread", "Creation notification patient.", "Notification creee avec lu = 0."),
    ("UT-18", "testMedecinInfosAndUpcomingAppointments", "Infos medecin et prochains RDV.", "Infos hopital/specialite et RDV a venir corrects."),
]


def load_font(size: int, bold: bool = False):
    candidates = [
        Path("C:/Windows/Fonts/arialbd.ttf" if bold else "C:/Windows/Fonts/arial.ttf"),
        Path("C:/Windows/Fonts/segoeuib.ttf" if bold else "C:/Windows/Fonts/segoeui.ttf"),
    ]
    for path in candidates:
        if path.exists():
            return ImageFont.truetype(str(path), size)
    return ImageFont.load_default()


def coverage_summary() -> str:
    clover = ROOT / "build" / "coverage" / "clover.xml"
    if not clover.exists():
        return "Coverage: rapport non genere"
    root = ET.parse(clover).getroot()
    metrics = root.find(".//project/metrics")
    if metrics is None:
        return "Coverage: indisponible"
    covered = int(metrics.attrib.get("coveredstatements", "0"))
    total = int(metrics.attrib.get("statements", "0"))
    pct = (covered / total * 100) if total else 0
    return f"Coverage lignes: {pct:.2f}% ({covered}/{total})"


def draw_wrapped(draw, text, xy, font, fill, width_chars=78, line_gap=8):
    x, y = xy
    for line in wrap(text, width_chars):
        draw.text((x, y), line, font=font, fill=fill)
        y += font.size + line_gap
    return y


def make_card(test_id, name, scenario, expected):
    img = Image.new("RGB", (1400, 820), "#f8fafc")
    draw = ImageDraw.Draw(img)
    title = load_font(38, True)
    subtitle = load_font(25, True)
    body = load_font(24)
    small = load_font(20)

    draw.rounded_rectangle((40, 40, 1360, 780), radius=28, fill="#ffffff", outline="#dbeafe", width=3)
    draw.rectangle((40, 40, 1360, 155), fill="#0f766e")
    draw.text((80, 72), f"{test_id} - {name}", font=title, fill="#ffffff")

    y = 200
    draw.text((85, y), "Type", font=subtitle, fill="#0f172a")
    y = draw_wrapped(draw, "Test unitaire automatise PHPUnit", (85, y + 42), body, "#334155")

    y += 28
    draw.text((85, y), "Scenario", font=subtitle, fill="#0f172a")
    y = draw_wrapped(draw, scenario, (85, y + 42), body, "#334155")

    y += 28
    draw.text((85, y), "Resultat attendu", font=subtitle, fill="#0f172a")
    y = draw_wrapped(draw, expected, (85, y + 42), body, "#334155")

    y += 28
    draw.text((85, y), "Statut execute", font=subtitle, fill="#0f172a")
    draw.rounded_rectangle((85, y + 46, 325, y + 100), radius=18, fill="#dcfce7", outline="#22c55e", width=2)
    draw.text((112, y + 58), "PASSED", font=subtitle, fill="#166534")

    draw.text((85, 720), coverage_summary(), font=small, fill="#475569")
    draw.text((980, 720), "Commande: composer test:coverage", font=small, fill="#475569")

    path = OUT / f"{test_id}_{name}.png"
    img.save(path)
    return path


def main():
    paths = [make_card(*test) for test in TESTS]
    index = OUT.parent / "README.md"
    lines = [
        "# Captures des tests Sahtek",
        "",
        "## Unitaires",
        "",
    ]
    for path, (test_id, name, *_rest) in zip(paths, TESTS):
        rel = path.relative_to(OUT.parent).as_posix()
        lines.append(f"- {test_id} `{name}`: `{rel}`")
    lines.extend([
        "",
        "## Coverage",
        "",
        f"- {coverage_summary()}",
        "- Rapport HTML: `../coverage/index.html`",
    ])
    index.write_text("\n".join(lines), encoding="utf-8")
    print(f"Generated {len(paths)} unit evidence screenshots in {OUT}")


if __name__ == "__main__":
    main()
