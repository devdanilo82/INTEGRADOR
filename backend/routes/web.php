<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $html = <<<'HTML'
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>403 | Acceso Denegado</title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Cinzel:wght@700;900&family=JetBrains+Mono:wght@400;700&display=swap');

    * { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      min-height: 100vh;
      background: radial-gradient(circle at center, #18090c 0%, #070709 75%);
      color: #e4e4e7;
      font-family: 'JetBrains Mono', monospace;
      display: grid;
      place-items: center;
      overflow: hidden;
      padding: 20px;
    }

    body::before {
      content: "";
      position: fixed;
      inset: 0;
      background-image:
        linear-gradient(rgba(220, 38, 38, 0.04) 1px, transparent 1px),
        linear-gradient(90deg, rgba(220, 38, 38, 0.04) 1px, transparent 1px);
      background-size: 36px 36px;
      pointer-events: none;
    }

    @keyframes floatSkull {
      0%, 100% { transform: translateY(0px) rotate(-2deg); }
      50%      { transform: translateY(-10px) rotate(2deg); }
    }

    @keyframes jawChatter {
      0%, 100% { transform: translateY(0); }
      50%      { transform: translateY(4px); }
    }

    @keyframes pulseGlow {
      0%, 100% { filter: drop-shadow(0 0 12px rgba(239, 68, 68, 0.45)); }
      50%      { filter: drop-shadow(0 0 26px rgba(239, 68, 68, 0.9)); }
    }

    .card {
      position: relative;
      max-width: 580px;
      width: 100%;
      background: rgba(12, 12, 16, 0.92);
      border: 1px solid rgba(239, 68, 68, 0.35);
      border-radius: 16px;
      padding: 40px 30px;
      text-align: center;
      box-shadow: 0 25px 60px rgba(0, 0, 0, 0.85), inset 0 0 30px rgba(220, 38, 38, 0.08);
    }

    .skulls-row {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 24px;
      margin-bottom: 18px;
    }

    .skull-main {
      animation: floatSkull 3.2s ease-in-out infinite, pulseGlow 2.5s infinite;
    }

    .skull-side {
      opacity: 0.65;
      transform: scale(0.75);
      animation: floatSkull 2.6s ease-in-out infinite reverse;
    }

    .jaw {
      animation: jawChatter 0.9s infinite ease-in-out;
    }

    .code {
      font-family: 'Cinzel', serif;
      font-size: clamp(3.5rem, 9vw, 5.2rem);
      font-weight: 900;
      letter-spacing: 6px;
      color: #ef4444;
      text-shadow: 0 0 25px rgba(239, 68, 68, 0.5);
      line-height: 1;
    }

    .subtitle {
      font-family: 'Cinzel', serif;
      font-size: 1.25rem;
      letter-spacing: 4px;
      text-transform: uppercase;
      color: #fca5a5;
      margin: 10px 0 20px;
    }

    .divider {
      height: 1px;
      background: linear-gradient(90deg, transparent, #ef4444, transparent);
      margin: 18px auto;
      width: 80%;
    }

    p {
      font-size: 0.9rem;
      color: #a1a1aa;
      line-height: 1.6;
    }

    .tag {
      display: inline-block;
      margin-top: 22px;
      padding: 6px 14px;
      font-size: 0.75rem;
      letter-spacing: 1.5px;
      color: #f87171;
      background: rgba(239, 68, 68, 0.1);
      border: 1px solid rgba(239, 68, 68, 0.3);
      border-radius: 999px;
    }
  </style>
</head>
<body>
  <div class="card">
    <div class="skulls-row">
      <!-- Calavera izquierda -->
      <svg class="skull-side" width="76" height="88" viewBox="0 0 100 115" fill="none">
        <path d="M20 46C20 24 34 10 50 10C66 10 80 24 80 46C80 58 74 66 68 71V83H32V71C26 66 20 58 20 46Z" fill="#d4d4d8"/>
        <circle cx="38" cy="48" r="9" fill="#09090b"/>
        <circle cx="62" cy="48" r="9" fill="#09090b"/>
        <circle cx="38" cy="48" r="3" fill="#ef4444"/>
        <circle cx="62" cy="48" r="3" fill="#ef4444"/>
        <path d="M50 57L45 67H55L50 57Z" fill="#09090b"/>
        <rect x="36" y="86" width="28" height="14" rx="4" fill="#a1a1aa"/>
        <line x1="43" y1="86" x2="43" y2="100" stroke="#09090b" stroke-width="2"/>
        <line x1="50" y1="86" x2="50" y2="100" stroke="#09090b" stroke-width="2"/>
        <line x1="57" y1="86" x2="57" y2="100" stroke="#09090b" stroke-width="2"/>
      </svg>

      <!-- Calavera central con huesos cruzados -->
      <svg class="skull-main" width="110" height="122" viewBox="0 0 120 130" fill="none">
        <!-- Huesos cruzados -->
        <path d="M18 98L102 42M102 98L18 42" stroke="#71717a" stroke-width="8" stroke-linecap="round"/>
        <circle cx="16" cy="40" r="6" fill="#71717a"/><circle cx="21" cy="46" r="6" fill="#71717a"/>
        <circle cx="104" cy="40" r="6" fill="#71717a"/><circle cx="99" cy="46" r="6" fill="#71717a"/>
        <circle cx="16" cy="100" r="6" fill="#71717a"/><circle cx="21" cy="94" r="6" fill="#71717a"/>
        <circle cx="104" cy="100" r="6" fill="#71717a"/><circle cx="99" cy="94" r="6" fill="#71717a"/>
        <!-- Cráneo -->
        <path d="M26 48C26 23 41 10 60 10C79 10 94 23 94 48C94 61 87 70 80 76V89H40V76C33 70 26 61 26 48Z" fill="#f4f4f5"/>
        <circle cx="46" cy="50" r="11" fill="#09090b"/>
        <circle cx="74" cy="50" r="11" fill="#09090b"/>
        <circle cx="46" cy="50" r="4" fill="#ef4444"/>
        <circle cx="74" cy="50" r="4" fill="#ef4444"/>
        <path d="M60 60L54 72H66L60 60Z" fill="#09090b"/>
        <!-- Mandíbula animada -->
        <g class="jaw">
          <rect x="43" y="92" width="34" height="16" rx="5" fill="#d4d4d8"/>
          <line x1="51" y1="92" x2="51" y2="108" stroke="#09090b" stroke-width="2.5"/>
          <line x1="60" y1="92" x2="60" y2="108" stroke="#09090b" stroke-width="2.5"/>
          <line x1="69" y1="92" x2="69" y2="108" stroke="#09090b" stroke-width="2.5"/>
        </g>
      </svg>

      <!-- Calavera derecha -->
      <svg class="skull-side" width="76" height="88" viewBox="0 0 100 115" fill="none">
        <path d="M20 46C20 24 34 10 50 10C66 10 80 24 80 46C80 58 74 66 68 71V83H32V71C26 66 20 58 20 46Z" fill="#d4d4d8"/>
        <circle cx="38" cy="48" r="9" fill="#09090b"/>
        <circle cx="62" cy="48" r="9" fill="#09090b"/>
        <circle cx="38" cy="48" r="3" fill="#ef4444"/>
        <circle cx="62" cy="48" r="3" fill="#ef4444"/>
        <path d="M50 57L45 67H55L50 57Z" fill="#09090b"/>
        <rect x="36" y="86" width="28" height="14" rx="4" fill="#a1a1aa"/>
        <line x1="43" y1="86" x2="43" y2="100" stroke="#09090b" stroke-width="2"/>
        <line x1="50" y1="86" x2="50" y2="100" stroke="#09090b" stroke-width="2"/>
        <line x1="57" y1="86" x2="57" y2="100" stroke="#09090b" stroke-width="2"/>
      </svg>
    </div>

    <div class="code">403</div>
    <div class="subtitle">Forbidden Area</div>
    <div class="divider"></div>
    <p>No tienes autorización para cruzar este umbral.<br>Tu petición ha sido bloqueada por el servidor.</p>
    <span class="tag">HTTP 403 • ACCESS RESTRICTED</span>
  </div>
</body>
</html>
HTML;

    return response($html, 403)->header('Content-Type', 'text/html; charset=utf-8');
});
