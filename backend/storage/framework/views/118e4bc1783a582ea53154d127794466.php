<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 600px;
            margin: 40px auto;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }

        .header {
            background: linear-gradient(135deg, #fc5024 0%, #ffd60a 100%);
            padding: 48px 40px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: pulse 3s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }

        .logo {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .logo-icon {
            width: 48px;
            height: 48px;
            background: white;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 800;
            color: #fc5024;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }

        .logo-text {
            font-size: 36px;
            font-weight: 800;
            color: white;
            text-transform: lowercase;
            letter-spacing: -1px;
        }

        .header h1 {
            position: relative;
            z-index: 1;
            margin: 0;
            color: white;
            font-size: 28px;
            font-weight: 700;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .content {
            padding: 48px 40px;
        }

        .greeting {
            font-size: 24px;
            font-weight: 700;
            color: #1a1a1a;
            margin-bottom: 20px;
        }

        .message {
            font-size: 16px;
            color: #4a5568;
            margin-bottom: 24px;
            line-height: 1.8;
        }

        .button-container {
            text-align: center;
            margin: 32px 0;
        }

        .button {
            display: inline-block;
            padding: 18px 48px;
            background: linear-gradient(135deg, #fc5024 0%, #fd7e14 100%);
            color: white;
            text-decoration: none;
            border-radius: 12px;
            font-weight: 700;
            font-size: 16px;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 16px rgba(252, 80, 36, 0.4);
            transition: all 0.3s ease;
        }

        .button:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 24px rgba(252, 80, 36, 0.5);
        }

        .info-box {
            background: #f7fafc;
            border-left: 4px solid #fc5024;
            padding: 16px 20px;
            margin: 24px 0;
            border-radius: 8px;
        }

        .info-box p {
            margin: 0;
            color: #4a5568;
            font-size: 14px;
        }

        .info-box strong {
            color: #2d3748;
            display: block;
            margin-bottom: 4px;
        }

        .features {
            margin: 32px 0;
            padding: 24px;
            background: linear-gradient(135deg, #f7fafc 0%, #edf2f7 100%);
            border-radius: 12px;
        }

        .features h3 {
            font-size: 18px;
            color: #2d3748;
            margin-bottom: 16px;
            font-weight: 700;
        }

        .feature-list {
            list-style: none;
            padding: 0;
        }

        .feature-list li {
            padding: 8px 0;
            color: #4a5568;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .feature-list li::before {
            content: '✓';
            display: inline-block;
            width: 24px;
            height: 24px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-radius: 50%;
            text-align: center;
            line-height: 24px;
            font-weight: bold;
            flex-shrink: 0;
        }

        .divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, #e2e8f0, transparent);
            margin: 32px 0;
        }

        .help-section {
            background: #fff5f5;
            border: 1px solid #feb2b2;
            border-radius: 8px;
            padding: 16px 20px;
            margin: 24px 0;
        }

        .help-section p {
            margin: 0;
            color: #742a2a;
            font-size: 14px;
        }

        .footer {
            padding: 32px 40px;
            background: #f7fafc;
            text-align: center;
            border-top: 1px solid #e2e8f0;
        }

        .footer p {
            margin: 8px 0;
            color: #718096;
            font-size: 14px;
        }

        .footer a {
            color: #fc5024;
            text-decoration: none;
            font-weight: 600;
        }

        .footer a:hover {
            text-decoration: underline;
        }

        .social-links {
            margin-top: 16px;
            display: flex;
            justify-content: center;
            gap: 16px;
        }

        .social-links a {
            display: inline-block;
            width: 36px;
            height: 36px;
            background: #e2e8f0;
            border-radius: 50%;
            text-align: center;
            line-height: 36px;
            color: #4a5568;
            transition: all 0.3s ease;
        }

        .social-links a:hover {
            background: #fc5024;
            color: white;
            transform: translateY(-2px);
        }

        @media (max-width: 640px) {
            .container {
                margin: 20px;
                border-radius: 12px;
            }

            .header {
                padding: 32px 24px;
            }

            .content {
                padding: 32px 24px;
            }

            .footer {
                padding: 24px;
            }

            .button {
                padding: 16px 32px;
                font-size: 15px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="logo">
                <div class="logo-icon">S</div>
                <span class="logo-text">sleeve</span>
            </div>
            <h1>Verifică-ți adresa de email</h1>
        </div>

        <!-- Content -->
        <div class="content">
            <p class="greeting">Salut, <?php echo e($user->name); ?>! 👋</p>

            <p class="message">
                Bun venit în comunitatea Sleeve! Suntem încântați să te avem alături.
                Pentru a-ți activa contul și a începe să lansezi muzică la nivel profesional,
                te rugăm să verifici adresa de email făcând click pe butonul de mai jos.
            </p>

            <!-- CTA Button -->
            <div class="button-container">
                <a href="<?php echo e($verificationUrl); ?>" class="button">
                    Verifică Email-ul
                </a>
            </div>

            <!-- Info Box -->
            <div class="info-box">
                <strong>⏰ Link-ul expiră la:</strong>
                <p><?php echo e($expiresAt); ?></p>
            </div>

            <!-- Features Section -->
            <div class="features">
                <h3>Ce te așteaptă în Sleeve:</h3>
                <ul class="feature-list">
                    <li>Studio de lansare cu mastering automat</li>
                    <li>Jackpot AI - generare variante A/B optimizate</li>
                    <li>Analytics în timp real pentru toate lansările</li>
                    <li>Sistem de ticketing integrat</li>
                    <li>Campaign attribution și tracking avansat</li>
                </ul>
            </div>

            <div class="divider"></div>

            <!-- Alternative Link -->
            <p class="message" style="font-size: 14px; color: #718096;">
                Dacă butonul nu funcționează, copiază și lipește acest link în browser:
            </p>
            <p style="font-size: 13px; color: #4a5568; word-break: break-all; background: #f7fafc; padding: 12px; border-radius: 6px; font-family: monospace;">
                <?php echo e($verificationUrl); ?>

            </p>

            <!-- Help Section -->
            <div class="help-section">
                <p>
                    <strong>Nu ai creat acest cont?</strong><br>
                    Dacă nu ai solicitat crearea acestui cont, poți ignora acest email în siguranță.
                    Contul nu va fi activat fără verificarea adresei de email.
                </p>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p><strong>Întrebări? Suntem aici pentru tine!</strong></p>
            <p>
                Email: <a href="mailto:support@sleeve.ro">support@sleeve.ro</a><br>
                Documentație: <a href="https://sleeve.ro/docs">sleeve.ro/docs</a>
            </p>

            <div class="social-links">
                <a href="https://instagram.com/sleeve" title="Instagram">IG</a>
                <a href="https://twitter.com/sleeve" title="Twitter">TW</a>
                <a href="https://facebook.com/sleeve" title="Facebook">FB</a>
            </div>

            <div class="divider" style="margin: 24px 0;"></div>

            <p style="font-size: 12px;">
                © <?php echo e(date('Y')); ?> Sleeve. Toate drepturile rezervate.<br>
                <a href="https://sleeve.ro/terms">Termeni și Condiții</a> •
                <a href="https://sleeve.ro/privacy">Politică de Confidențialitate</a>
            </p>
        </div>
    </div>
</body>
</html>
<?php /**PATH /home/flarf/Documents/GitHub/sleeve/backend/resources/views/emails/verify-email.blade.php ENDPATH**/ ?>