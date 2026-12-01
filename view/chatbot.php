<?php
session_start();

// PREVENT BROWSER CACHING
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';

// Security check
if (!isset($_SESSION['id'])) {
    header('Location: login.php');
    exit();
}

$user_nom = $_SESSION['nom'] ?? 'Utilisateur';

// Smart Routing for "Mon Espace" button
$my_space_link = 'patient_dashboard.php';
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'ADMIN') $my_space_link = 'admin_dashboard.php';
    elseif ($_SESSION['role'] === 'MEDECIN') $my_space_link = 'doctor_dashboard.php';
    elseif ($_SESSION['role'] === 'SECRETAIRE') $my_space_link = 'secretaire_dashboard.php';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assistant IA | Sahtek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">
    <style>
        .chat-container { height: 70vh; display: flex; flex-direction: column; overflow: hidden; }
        .chat-body { flex-grow: 1; overflow-y: auto; padding: 1.5rem; }
        
        .chat-bubble { max-width: 75%; padding: 1rem 1.2rem; border-radius: 20px; margin-bottom: 1rem; position: relative; font-size: 0.95rem; line-height: 1.5; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        
        /* User Bubble - Deep Medical Blue */
        .chat-bubble.user { background: var(--deep-medical); color: white; border-bottom-right-radius: 4px; align-self: flex-end; margin-left: auto; }
        
        /* Bot Bubble - Glassy Mint */
        .chat-bubble.bot { background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(10px); border: 1px solid rgba(45, 212, 191, 0.3); color: #333; border-bottom-left-radius: 4px; align-self: flex-start; margin-right: auto; }
        
        .chat-input-area { background: rgba(255, 255, 255, 0.5); backdrop-filter: blur(10px); border-top: 1px solid rgba(11, 59, 95, 0.1); }
        
        /* Custom Scrollbar for Chat */
        .chat-body::-webkit-scrollbar { width: 6px; }
        .chat-body::-webkit-scrollbar-track { background: transparent; }
        .chat-body::-webkit-scrollbar-thumb { background: rgba(45, 212, 191, 0.5); border-radius: 10px; }
    </style>
</head>
<body>
    <div class="sahtek-transition">
        <div class="glass-slash light-green"></div>
        <div class="glass-slash dark-green"></div>
    </div>
    
    <div class="bg-blobs">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <nav class="navbar navbar-expand-lg glass-panel fixed-top px-3">
        <div class="container">
            <a class="navbar-brand fw-bold brand-text d-flex align-items-center gap-2" href="dashboard.php">
                <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
            </a>
            
            <div class="d-flex align-items-center gap-3">
                <span class="fw-bold brand-text me-2 d-none d-md-block">
                    <i class="bi bi-person-circle text-primary me-1"></i> 
                    <?= htmlspecialchars($user_nom) ?>
                </span>
                <a class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm" href="<?= $my_space_link ?>">
                    <i class="bi bi-grid-1x2 me-1"></i> Mon Espace
                </a>
                <a class="btn btn-outline-danger btn-sm rounded-pill px-4" href="logout.php">Déconnexion</a>
            </div>
        </div>
    </nav>
    
    <div style="margin-top: 100px;"></div>

    <div class="container pb-5">
        <div class="row justify-content-center">
            <div class="col-lg-8 animate-slide-up">
                
                <div class="text-center mb-4">
                    <div class="mx-auto mb-3 shadow-sm d-flex align-items-center justify-content-center" style="width: 70px; height: 70px; border-radius: 20px; background: rgba(45, 212, 191, 0.15); color: var(--fresh-mint); font-size: 2rem;">
                        <i class="bi bi-robot"></i>
                    </div>
                    <h2 class="fw-bold brand-text">Assistant Médical IA</h2>
                    <p class="text-muted">Un premier avis rapide et sécurisé, 24h/24.</p>
                </div>

                <div class="glass-card chat-container rounded-4 shadow-lg">
                    <div class="p-3 border-bottom d-flex align-items-center gap-3" style="background: rgba(255,255,255,0.4);">
                        <div class="position-relative">
                            <i class="bi bi-robot fs-3 text-primary"></i>
                            <span class="position-absolute bottom-0 start-100 translate-middle p-1 bg-success border border-light rounded-circle"></span>
                        </div>
                        <div>
                            <h6 class="mb-0 fw-bold brand-text">Sahtek Bot</h6>
                            <small class="text-success fw-medium">En ligne</small>
                        </div>
                    </div>

                    <div class="chat-body d-flex flex-column" id="chatBox">
                        <div class="chat-bubble bot">
                            Bonjour <?= htmlspecialchars(explode(' ', $user_nom)[0]) ?> ! Je suis l'assistant virtuel de Sahtek. Comment puis-je vous aider aujourd'hui ?
                        </div>
                    </div>

                    <div class="chat-input-area p-3">
                        <form id="chatForm" class="d-flex gap-2">
                            <input type="text" id="userInput" class="form-control bg-light border-0 py-3 px-4" placeholder="Décrivez vos symptômes ou posez une question..." style="border-radius: 30px;" autocomplete="off" required>
                            <button type="submit" class="btn btn-primary rounded-circle shadow-sm d-flex align-items-center justify-content-center" style="width: 54px; height: 54px;">
                                <i class="bi bi-send-fill fs-5"></i>
                            </button>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
    <script>
        const chatForm = document.getElementById('chatForm');
        const chatBox = document.getElementById('chatBox');
        const userInput = document.getElementById('userInput');

        // 🔥 NOUVEAU: La mémoire du bot !
        let chatHistory = [];

        function appendMessage(sender, message) {
            const bubble = document.createElement('div');
            bubble.classList.add('chat-bubble', sender);
            bubble.innerHTML = message;
            chatBox.appendChild(bubble);
            chatBox.scrollTop = chatBox.scrollHeight;
        }

        chatForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const message = userInput.value.trim();
            if (!message) return;

            // 1. Show User Message
            appendMessage('user', message);
            userInput.value = '';

            // 2. Save user message to history exactly how Gemini likes it
            chatHistory.push({
                "role": "user",
                "parts": [{ "text": message }]
            });

            // 3. Add typing indicator
            const typingId = 'typing-' + Date.now();
            const typingBubble = document.createElement('div');
            typingBubble.classList.add('chat-bubble', 'bot');
            typingBubble.id = typingId;
            typingBubble.innerHTML = "<em>Sahtek IA réfléchit...</em>";
            chatBox.appendChild(typingBubble);
            chatBox.scrollTop = chatBox.scrollHeight;

            // 4. Send the WHOLE HISTORY to the PHP Backend
            fetch('../controller/chat_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ history: chatHistory })
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById(typingId).remove();
                appendMessage('bot', data.reply);

                // 5. Save the bot's reply to history so it remembers what it said!
                if(data.reply && !data.reply.includes("Erreur")) {
                    // Strip HTML tags for the backend memory
                    let cleanReply = data.reply.replace(/<[^>]*>?/gm, '');
                    chatHistory.push({
                        "role": "model",
                        "parts": [{ "text": cleanReply }]
                    });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById(typingId).remove();
                appendMessage('bot', "<strong class='text-danger'>Je n'arrive pas à répondre pour le moment.</strong>");
            });
        });
    </script>
</body>
</html>