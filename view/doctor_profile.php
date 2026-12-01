<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil médecin | Sahtek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">
    <style>
        .profile-hero {
            padding: 140px 0 40px 0;
            position: relative;
        }
        .doctor-img {
            width: 160px;
            height: 160px;
            object-fit: cover;
            border: 6px solid white;
            box-shadow: 0 8px 25px rgba(0,0,0,.15);
            margin-top: -80px;
        }
    </style>
</head>
<body>
    <!-- Background Blobs -->
    <div class="bg-blobs">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <nav class="navbar navbar-expand-lg glass-panel fixed-top py-3">
        <div class="container">
            <a class="navbar-brand fw-bold brand-text d-flex align-items-center gap-2" href="dashboard.php">
                <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
            </a>
            <div class="d-flex align-items-center gap-3">
                <a class="btn btn-outline-primary rounded-pill px-4" href="search_doctors.php"><i class="bi bi-arrow-left me-2"></i>Retour</a>
            </div>
        </div>
    </nav>

    <div class="profile-hero">
        <div class="container text-center animate-slide-up">
            <!-- Header Background space -->
        </div>
    </div>

    <div class="container mb-5 pb-5 position-relative" style="z-index: 10;">
        <div class="row justify-content-center">
            <div class="col-lg-8 animate-slide-up" style="animation-delay: 0.2s;">
                <div class="glass-card p-5 text-center">
                    <img src="https://images.unsplash.com/photo-1559839734-2b71ea197ec2?auto=format&fit=crop&w=400&q=80" alt="Doctor" class="rounded-circle doctor-img mb-4">
                    
                    <h2 class="fw-bold brand-text mb-2 d-flex justify-content-center align-items-center gap-2">Amira Trabelsi <i class="bi bi-patch-check-fill text-primary fs-4"></i></h2>
                    <p class="fw-medium fs-5 mb-4" style="color: var(--fresh-mint);"><i class="bi bi-heart-pulse"></i> Spécialiste en cardiologie</p>

                    <div class="mb-4">
                        <span class="badge py-2 px-3 rounded-pill mx-1" style="background: rgba(11, 59, 95, 0.08); color: var(--deep-medical); font-size: 0.95rem; font-weight: 500;"><i class="bi bi-building me-1"></i> Clinique Pasteur, Tunis</span>
                        <span class="badge py-2 px-3 rounded-pill mx-1" style="background: rgba(45,212,191,0.15); color: #1bb3a0; font-size: 0.95rem; font-weight: 500;"><i class="bi bi-calendar-check me-1"></i> Rendez-vous disponibles</span>
                    </div>

                    <hr class="my-5" style="border-color: rgba(11, 59, 95, 0.1);">

                    <div class="row text-start mb-4 g-5">
                        <div class="col-md-6">
                            <div class="d-flex align-items-start gap-4">
                                <div class="icon-circle" style="width:50px;height:50px;background:rgba(45,212,191,0.1);color:var(--fresh-mint);display:flex;align-items:center;justify-content:center;border-radius:15px;font-size:1.5rem;"><i class="bi bi-envelope"></i></div>
                                <div>
                                    <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.8rem; letter-spacing: 0.5px;">Email</div>
                                    <div class="fw-medium brand-text" style="font-size: 1.1rem;">amira.trabelsi@medical.tn</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-start gap-4">
                                <div class="icon-circle" style="width:50px;height:50px;background:rgba(45,212,191,0.1);color:var(--fresh-mint);display:flex;align-items:center;justify-content:center;border-radius:15px;font-size:1.5rem;"><i class="bi bi-telephone"></i></div>
                                <div>
                                    <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.8rem; letter-spacing: 0.5px;">Téléphone</div>
                                    <div class="fw-medium brand-text" style="font-size: 1.1rem;">+216 71 123 456</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-start gap-4">
                                <div class="icon-circle" style="width:50px;height:50px;background:rgba(255, 179, 71, 0.15);color:var(--warm-accent);display:flex;align-items:center;justify-content:center;border-radius:15px;font-size:1.5rem;"><i class="bi bi-mortarboard"></i></div>
                                <div>
                                    <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.8rem; letter-spacing: 0.5px;">Qualification</div>
                                    <div class="fw-medium brand-text" style="font-size: 1.1rem;">FMT Tunis, cardiologie</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-start gap-4">
                                <div class="icon-circle" style="width:50px;height:50px;background:rgba(11, 59, 95, 0.1);color:var(--deep-medical);display:flex;align-items:center;justify-content:center;border-radius:15px;font-size:1.5rem;"><i class="bi bi-clock"></i></div>
                                <div>
                                    <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.8rem; letter-spacing: 0.5px;">Horaires de consultation</div>
                                    <div class="fw-medium brand-text" style="font-size: 1.1rem;">Lun-Ven, 09:00 - 17:00</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid mt-5">
                        <a href="search_doctors.php" class="btn btn-primary btn-lg shadow rounded-pill py-3" style="font-size: 1.1rem;"><i class="bi bi-calendar-plus me-2"></i>Demander un rendez-vous</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
