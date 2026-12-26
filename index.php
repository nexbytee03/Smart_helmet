<?php require_once __DIR__.'/common/auth.php';$title='Smart Safety Helmet';$isLanding=true;include __DIR__.'/common/navbar.php'; ?>
<section class="safety-hero" aria-labelledby="hero-title">
<div class="hero-grid" aria-hidden="true"></div>
<div class="container-xl hero-layout">
<div class="hero-copy"><div class="eyebrow"><span></span> SMART SAFETY HELMET SYSTEM</div>
<h1 id="hero-title">Every worker.<br>Every shift.<br><em>Safer together.</em></h1>
<p>Stay connected to your team. Monitor helmet readings, spot hazards, and bring critical alerts into one clear view.</p>
<div class="hero-actions"><a class="btn festival-primary" href="/supervisor/supervisor_login.php">Supervisor Portal <span aria-hidden="true">↗</span></a><a class="hero-secondary" href="/admin/admin_login.php">Admin Portal <span aria-hidden="true">→</span></a></div>
<div class="hero-caption">Built for the people behind every operation.</div></div>
<div class="helmet-stage" aria-label="Illustration of a connected safety helmet">
<div class="helmet-orbit orbit-one"></div><div class="helmet-orbit orbit-two"></div>
<div class="hardware-tag"><span class="signal-dot"></span> CONNECTED SAFETY</div>
<svg class="helmet-art" viewBox="0 0 600 500" role="img" aria-labelledby="helmet-title"><title id="helmet-title">Smart helmet with an integrated sensor module</title><defs>
<linearGradient id="shell" x1="0" y1="0" x2=".8" y2="1"><stop stop-color="#ffe9a3"/><stop offset=".38" stop-color="#ffbd33"/><stop offset="1" stop-color="#d6640a"/></linearGradient>
<linearGradient id="brim" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#ffd36b"/><stop offset="1" stop-color="#eb7514"/></linearGradient>
<linearGradient id="ridge" x1="0" y1="0" x2="1" y2="0"><stop stop-color="#c76a0b"/><stop offset=".55" stop-color="#ffe09b"/><stop offset="1" stop-color="#f5a21a"/></linearGradient>
<filter id="shadow"><feGaussianBlur stdDeviation="14"/></filter></defs>
<ellipse cx="304" cy="413" rx="201" ry="22" fill="#000" opacity=".5" filter="url(#shadow)"/>
<path d="M125 332C117 209 171 116 280 103C391 89 473 179 475 323L423 357L188 367Z" fill="url(#shell)"/>
<path d="M268 106C249 167 254 256 265 329L307 326C294 243 289 164 306 103Z" fill="url(#ridge)"/>
<path d="M149 298C151 209 184 153 232 132" fill="none" stroke="#fff0bd" stroke-width="8" opacity=".45" stroke-linecap="round"/>
<path d="M119 321C187 348 371 347 471 310L521 343C541 355 531 374 508 381C370 430 178 409 82 366C59 354 77 331 119 321Z" fill="url(#brim)"/>
<path d="M83 366C191 408 379 422 509 381L503 392C348 444 173 414 83 379Z" fill="#8f4312"/>
<path d="M355 216L436 205L454 284L369 299Z" fill="#202a2c" stroke="#60665d" stroke-width="3"/>
<path d="M369 230L425 222L433 253L377 262Z" fill="#0b1618"/>
<circle cx="402" cy="241" r="7" fill="#8bf0cb"/><path d="M386 276L430 267" stroke="#87918c" stroke-width="4"/>
<path d="M435 205L429 166" stroke="#273131" stroke-width="7" stroke-linecap="round"/>
<path d="M450 158Q471 170 467 190M463 144Q496 165 486 199" fill="none" stroke="#ffc747" stroke-width="3" opacity=".7" stroke-linecap="round"/>
</svg>
<div class="art-label label-sensor"><span>01 / SENSING</span><strong>Awareness starts here.</strong></div>
<div class="art-label label-link"><span>02 / CONNECTION</span><strong>ESP32 + LoRa</strong></div>
<div class="illustration-note">Concept illustration · sensor values appear after login</div>
</div></div>
<div class="hero-bottom container-xl"><div><span class="bottom-icon" aria-hidden="true">◎</span><strong>Worker monitoring</strong><span>Know your team's status</span></div><div><span class="bottom-icon" aria-hidden="true">↗</span><strong>Hazard alerts</strong><span>See what needs attention</span></div><a href="#access">Explore your workspace <span aria-hidden="true">↓</span></a></div>
</section>
<section class="access-section container-xl" id="access"><div class="section-intro"><div><div class="eyebrow">YOUR WORKSPACE</div><h2>One system. Two perspectives.</h2></div><p>Choose your role to securely access the tools your work needs.</p></div>
<div class="access-grid"><article class="access-card"><span class="access-number">01</span><div><h3>Supervisor Portal</h3><p>Monitor assigned workers, review sensor readings, and acknowledge hazard alerts.</p><a href="/supervisor/supervisor_login.php">Login as Supervisor <span aria-hidden="true">→</span></a></div></article><article class="access-card"><span class="access-number">02</span><div><h3>Admin Portal</h3><p>Manage supervisors, workers, helmet assignments, and registered work locations.</p><a href="/admin/admin_login.php">Login as Admin <span aria-hidden="true">→</span></a></div></article></div>
<div class="system-path"><span>FROM FIELD TO DASHBOARD</span><p>Sensors <b>→</b> Helmet ESP32 <b>→</b> LoRa <b>→</b> Gateway ESP32 <b>→</b> Monitoring dashboard</p></div></section>
<?php include __DIR__.'/common/footer.php'; ?>
