<?php
// Session handling code remains the same
if (!isset($_SESSION['session_already_started'])) {
    if (function_exists('session_status')) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    } else {
        if (session_id() === '') {
            session_start();
        }
    }
}

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <!-- Meta tags and other head content remain the same -->
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="description" content="Professional physical therapy services to help you move better and feel better.">
  <!-- Other meta tags... -->

  <!-- Title -->
  <title>TheraCare - Professional Therapy Services</title>

  <!-- Favicon - Consider adding a real favicon -->
  <link rel="shortcut icon" href="https://preline.co/favicon.ico">

  <!-- Font -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- CSS Libraries -->
  <link rel="stylesheet" href="https://preline.co/assets/css/main.min.css">
  <link href="https://cdn.jsdelivr.net/npm/flowbite@3.1.2/dist/flowbite.min.css" rel="stylesheet" />
  <script src="https://unpkg.com/@tailwindcss/browser@4"></script>
  
  <!-- Enhanced Custom CSS -->
  <style>
    /* Override dropdown visibility */
    .user-dropdown-menu,
    .profile-dropdown-menu,
    .dropdown-menu {
      display: none !important;
      visibility: visible !important;
      opacity: 1 !important;
      z-index: 9999 !important;
    }

    .user-dropdown-menu.show,
    .profile-dropdown-menu.show,
    .dropdown-menu.show {
      display: block !important;
    }
    
    /* Make sure dropdown container is positioned correctly */
    .dropdown, 
    .user-dropdown, 
    .profile-dropdown {
      position: relative !important;
    }
    
    :root {
      --primary-color: #0E4991; /* Main blue color */
      --primary-hover: #0D3A73; /* Slightly darker blue for hover states */
      --secondary-color: #3B82F6; /* Lighter blue for accents */
      --accent-color: #60A5FA; /* Even lighter blue for subtle highlights */
      --text-light: #F9FAFB;
      --text-dark: #1F2937;
    }
    
    body {
      font-family: 'Inter', sans-serif;
      scroll-behavior: smooth;
    }
    
    /* Fixed navbar container with proper glow effect */
    .navbar-container {
      overflow: hidden;
      position: relative;
      border-radius: 1rem;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
      transition: all 0.3s ease;
    }
    
    /* Solid background layer */
    .navbar-bg {
      position: absolute;
      inset: 0;
      background-color: rgba(14, 73, 145, 0.95);
      border-radius: 1rem;
    }
    
    /* Glow effect that's properly aligned */
    .navbar-glow {
      position: absolute;
      inset: 0;
      background: linear-gradient(to right, 
                  rgba(14, 73, 145, 0.8) 0%, 
                  rgba(14, 73, 145, 0.9) 50%,
                  rgba(14, 73, 145, 0.8) 100%);
      box-shadow: 0 0 15px 1px rgba(96, 165, 250, 0.3);
      border: 1px solid rgba(255, 255, 255, 0.1);
      border-radius: 1rem;
      pointer-events: none;
    }
    
    /* For backwards compatibility */
    .navbar-glass {
      background: transparent;
      position: relative;
      z-index: 10;
    }
    
    /* Animated glow for navbar */
    @keyframes subtle-glow {
      0% { box-shadow: 0 0 15px 1px rgba(96, 165, 250, 0.2); }
      50% { box-shadow: 0 0 20px 2px rgba(96, 165, 250, 0.4); }
      100% { box-shadow: 0 0 15px 1px rgba(96, 165, 250, 0.2); }
    }
    
    .navbar-glow {
      animation: subtle-glow 4s infinite ease-in-out;
    }
    
    .nav-item {
      position: relative;
      transition: all 0.3s ease;
    }
    
    .nav-item::after {
      content: '';
      position: absolute;
      width: 0;
      height: 2px;
      bottom: 0;
      left: 0;
      background-color: var(--accent-color);
      transition: width 0.3s ease;
    }
    
    .nav-item:hover::after,
    .nav-item.active::after {
      width: 100%;
    }
    
    .nav-item.active {
      color: var(--accent-color) !important;
      font-weight: 500;
    }
    
    .btn-primary {
      background-color: var(--primary-color);
      transition: all 0.3s ease;
    }
    
    .btn-primary:hover {
      background-color: var(--primary-hover);
      transform: translateY(-2px);
    }
    
    /* Original dropdown CSS with fixes */
    .dropdown-menu {
      border-radius: 12px;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
      transform-origin: top center;
      transition: all 0.2s ease-out;
      opacity: 0;
      transform: translateY(-10px) scale(0.98);
      visibility: hidden;
      /* Add z-index to ensure it displays above other elements */
      z-index: 50;
      /* Make sure position is set properly */
      position: absolute;
    }

    .dropdown-menu.show {
      opacity: 1;
      transform: translateY(0) scale(1);
      visibility: visible;
      display: block !important; /* Force display with !important */
    }

    /* Make sure the dropdown trigger has position relative */
    .dropdown, .user-dropdown {
      position: relative;
    }
    
    /* Mobile menu slide-in effect */
    .mobile-menu {
      transform: translateX(-100%);
      transition: transform 0.3s ease-in-out;
    }
    
    .mobile-menu.show {
      transform: translateX(0);
    }
    
    /* Enhanced Logo styles with animations instead of glow */
    .logo-container {
      position: relative;
      padding: 0.5rem;
      border-radius: 1rem;
      z-index: 10;
      overflow: hidden;
    }
    
    /* Create a subtle gradient background that moves */
    .logo-container::before {
      content: '';
      position: absolute;
      inset: 0;
      border-radius: 1rem;
      background: linear-gradient(120deg, 
                  rgba(96, 165, 250, 0) 30%, 
                  rgba(96, 165, 250, 0.2) 38%, 
                  rgba(96, 165, 250, 0.2) 40%, 
                  rgba(96, 165, 250, 0) 48%);
      background-size: 200% 100%;
      z-index: -1;
      animation: shimmer 3s infinite linear;
    }
    
    @keyframes shimmer {
      0% { background-position: 100% 50%; }
      100% { background-position: 0% 50%; }
    }
    
    /* Enhanced Logo hover effect */
    .logo-hover {
      transition: all 0.4s ease;
    }
    
    .logo-hover:hover {
      transform: scale(1.08);
    }
    
    /* Bone animation */
    @keyframes floatBone {
      0% { transform: translateY(0) rotate(0deg); }
      25% { transform: translateY(-2px) rotate(2deg); }
      50% { transform: translateY(0) rotate(0deg); }
      75% { transform: translateY(2px) rotate(-2deg); }
      100% { transform: translateY(0) rotate(0deg); }
    }
    
    .bone-icon {
      animation: floatBone 6s ease-in-out infinite;
      transform-origin: center center;
    }
    
    /* Text animations */
    @keyframes colorCycle {
      0% { fill: #ffffff; }
      25% { fill: #94c6ff; }
      50% { fill: #ffffff; }
      75% { fill: #e2edff; }
      100% { fill: #ffffff; }
    }
    
    .logo-text {
      animation: colorCycle 8s infinite;
    }
    
    .logo-subtitle {
      animation: fadeInOut 4s infinite alternate;
      opacity: 0.8;
    }
    
    @keyframes fadeInOut {
      0% { opacity: 0.7; }
      100% { opacity: 1; }
    }
    
    /* Scroll indicator */
    .scroll-indicator {
      height: 3px;
      background-color: var(--accent-color);
      position: fixed;
      top: 0;
      left: 0;
      z-index: 9999;
      width: 0%;
      transition: width 0.1s ease;
    }
    
    /* Custom Dropdown Styles */
    .user-dropdown {
      position: relative;
      display: inline-block;
    }
    
    .user-dropdown-button {
      display: flex;
      align-items: center;
      background-color: rgba(255, 255, 255, 0.1);
      border-radius: 9999px;
      padding: 0.5rem 1rem;
      color: white;
      cursor: pointer;
      border: 1px solid rgba(255, 255, 255, 0.2);
      transition: all 0.3s ease;
    }
    
    .user-dropdown-button:hover {
      background-color: rgba(255, 255, 255, 0.2);
    }
    
    .user-dropdown-menu {
      position: absolute;
      right: 0;
      top: 120%;
      background-color: white;
      border-radius: 0.5rem;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
      min-width: 12rem;
      z-index: 50;
      display: none;
    }
    
    .user-dropdown-menu.show {
      display: block;
    }
    
    .user-dropdown-item {
      display: flex;
      align-items: center;
      padding: 0.75rem 1rem;
      color: #1F2937;
      font-size: 0.875rem;
      transition: all 0.2s ease;
    }
    
    .user-dropdown-item:hover {
      background-color: #F3F4F6;
    }
    
    .user-dropdown-item svg {
      margin-right: 0.75rem;
    }
    
    .user-dropdown-divider {
      border-top: 1px solid #E5E7EB;
      margin: 0.25rem 0;
    }
    
    .user-dropdown-logout {
      color: #EF4444;
    }
    
    .user-dropdown-logout:hover {
      background-color: #FEE2E2;
    }
    
    /* Additional fixes for navbar responsiveness */
    @media (max-width: 768px) {
      /* Make navbar more compact on mobile */
      header .navbar-glass {
        padding: 0 0.5rem;
      }
      
      /* Simplify animations on mobile but keep them visible */
      .logo-hover svg {
        height: 3.25rem;
      }
      
      /* Reduce animation intensity on mobile */
      .bone-icon {
        animation-duration: 8s;
      }
      
      .logo-text {
        animation-duration: 10s;
      }
      
      /* Ensure buttons don't overflow */
      .flex-shrink-0 button,
      .flex-shrink-0 a {
        padding-left: 0.75rem;
        padding-right: 0.75rem;
      }
      
      /* Mobile menu overlay */
      #navbar-collapse.mobile-active {
        display: block;
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background-color: var(--primary-color);
        padding: 1rem;
        border-radius: 0 0 1rem 1rem;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        z-index: 40;
      }
      
      #navbar-collapse.mobile-active .flex {
        flex-direction: column;
        align-items: flex-start;
      }
      
      #navbar-collapse.mobile-active .nav-item {
        width: 100%;
        padding: 0.75rem 0;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
      }
      
      #navbar-collapse.mobile-active .nav-item:last-child {
        border-bottom: none;
      }
    }

    /* Fix dropdown positioning and display */
    .hs-dropdown-menu,
    .dropdown-menu {
      transform: none !important;
      opacity: 0;
      visibility: hidden;
      pointer-events: none;
    }

    .hs-dropdown-menu.show,
    .dropdown-menu.show {
      opacity: 1;
      visibility: visible;
      pointer-events: auto;
    }

    /* Ensure proper z-index for all dropdown menus */
    .dropdown-menu {
      z-index: 100;
    }

    /* Ensure buttons don't grow too large */
    .btn-primary, 
    .group, 
    button {
      white-space: nowrap;
    }

    /* Improve navbar spacing */
    .nav-item {
      white-space: nowrap;
      margin: 0 0.25rem;
    }

    /* Add subtle hover effect to all interactive elements */
    a, button {
      transition: all 0.2s ease;
    }

    /* Remove fixed dimensions from flex containers */
    .flex {
      width: auto;
    }

    /* Ensure navbar is always on top */
    header {
      z-index: 1000;
    }
  </style>
</head>

<body class="bg-gray-50">
  <!-- Scroll progress indicator -->
  <div class="scroll-indicator" id="scrollIndicator"></div>

  <!-- Enhanced Navbar with Fixed Glow -->
  <header class="fixed top-0 left-0 right-0 z-50 py-3 px-4 sm:px-6 lg:px-8">
    <!-- Updated navbar container with layered structure for proper glow alignment -->
    <div class="navbar-container mx-auto max-w-7xl">
      <!-- Solid background layer -->
      <div class="navbar-bg"></div>
      
      <!-- Glow effect layer -->
      <div class="navbar-glow"></div>
      
      <!-- Content layer -->
      <div class="navbar-glass px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">
          <!-- Logo on the left - enhanced with animation -->
          <div class="flex-shrink-0 logo-container">
            <a href="<?php echo (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]"; ?>" 
               class="flex items-center logo-hover" 
               title="TheraCare"
               aria-label="TheraCare Home">
              <svg class="w-auto h-14 logo-svg" viewBox="0 0 240 60" xmlns="http://www.w3.org/2000/svg">
                <!-- Animated Bone Shape -->
                <g transform="translate(12, 10)" class="bone-icon">
                  <path d="M20,10 Q14,6 15,0 Q25,2 30,8 L45,23 Q51,28 55,25 Q57,15 50,10 Q56,5 60,15 Q58,25 50,27 Q45,30 40,25 L25,10 Q19,4 15,5 Q13,15 20,10 Z" 
                        fill="#ffffff" stroke="#ffffff" stroke-width="1.5" class="bone-path"/>
                </g>
                
                <!-- Animated TheraCare Text -->
                <text x="75" y="35" font-family="Inter, sans-serif" font-weight="700" font-size="30" fill="#ffffff" class="logo-text">
                  TheraCare
                </text>
                
                <!-- Subtitle with gradient -->
                <text x="75" y="48" font-family="Inter, sans-serif" font-weight="500" font-size="12" fill="#ffffff" class="logo-subtitle">
                  PHYSICAL THERAPY
                </text>
              </svg>
            </a>
          </div>
          
          <!-- Navigation items in the middle - changed from w-3/5 to flex-grow and added justify-center -->
          <div id="navbar-collapse" class="hidden md:flex md:flex-grow md:items-center md:justify-center">
            <div class="flex flex-col gap-y-4 md:flex-row md:items-center md:gap-x-7 md:mt-0">
              <!-- Home link with active state -->
              <a class="nav-item text-sm font-medium text-white hover:text-accent-color md:py-4 focus:outline-none focus:text-accent-color flex items-center <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>" 
                 href="/TheraCare/index.php"
                 aria-label="Home">
                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                  <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
                Home
              </a>

              <?php
              if (!isset($_SESSION['user_id'])) {
                  // Show "About Us" when user is not logged in
              ?>
              <a class="nav-item text-sm font-medium text-white hover:text-accent-color md:py-4 focus:outline-none focus:text-accent-color flex items-center <?php echo ($current_page == 'about.php') ? 'active' : ''; ?>" 
                 href="#"
                 aria-label="About Us">
                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <circle cx="12" cy="12" r="10"></circle>
                  <path d="M12 16v-4"></path>
                  <path d="M12 8h.01"></path>
                </svg>
                About Us
              </a>
              <?php
              } else {
                  // Show "My Bookings" when user is logged in
              ?>
              <a class="nav-item text-sm font-medium text-white hover:text-accent-color md:py-4 focus:outline-none focus:text-accent-color flex items-center <?php echo ($current_page == 'booking.php') ? 'active' : ''; ?>" 
                 href="/TheraCare/patients/booking.php"
                 aria-label="My Bookings">
                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                  <line x1="16" y1="2" x2="16" y2="6"></line>
                  <line x1="8" y1="2" x2="8" y2="6"></line>
                  <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
                My Bookings
                <?php if (isset($_SESSION['pending_bookings']) && $_SESSION['pending_bookings'] > 0): ?>
                <span class="inline-flex items-center justify-center ml-2 w-5 h-5 text-xs font-semibold rounded-full bg-red-500 text-white"><?php echo $_SESSION['pending_bookings']; ?></span>
                <?php endif; ?>
              </a>
              <?php
              }
              ?>
              
              <a class="nav-item text-sm font-medium text-white hover:text-accent-color md:py-4 focus:outline-none focus:text-accent-color flex items-center <?php echo ($current_page == 'treatments.php') ? 'active' : ''; ?>" 
                 href="/TheraCare/pages/treatments.php"
                 aria-label="Treatments">
                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                  <polyline points="14 2 14 8 20 8"></polyline>
                  <line x1="16" y1="13" x2="8" y2="13"></line>
                  <line x1="16" y1="17" x2="8" y2="17"></line>
                  <polyline points="10 9 9 9 8 9"></polyline>
                </svg>
                Treatments
              </a>

              <a class="nav-item text-sm font-medium text-white hover:text-accent-color md:py-4 focus:outline-none focus:text-accent-color flex items-center <?php echo ($current_page == 'therapists.php') ? 'active' : ''; ?>" 
                 href="/TheraCare/therapists/therapists.php"
                 aria-label="Therapists"> 
                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"> 
                  <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path> 
                  <circle cx="9" cy="7" r="4"></circle> 
                  <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path> 
                  <path d="M16 3.13a4 4 0 0 1 0 7.75"></path> 
                </svg> 
                Therapists 
              </a>
              
              <!-- Enhanced dropdown menu -->
              <div class="hs-dropdown [--strategy:static] md:[--strategy:fixed] [--adaptive:none] md:py-4">
                <button type="button" 
                        class="flex items-center w-full text-sm font-medium text-white hover:text-accent-color focus:outline-none focus:text-accent-color group"
                        aria-expanded="false"
                        aria-haspopup="true"
                        id="services-dropdown-button"
                        aria-controls="services-dropdown">
                  <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="4" width="16" height="16" rx="2" ry="2"></rect>
                    <path d="M9 9h6v6H9z"></path>
                    <path d="m9 1 6 6"></path>
                    <path d="m9 23 6-6"></path>
                    <path d="m1 9 6 6"></path>
                    <path d="m23 9-6 6"></path>
                  </svg>
                  Services
                  <svg class="flex-shrink-0 ms-1 size-4 transition-transform duration-300 ease-in-out group-hover:rotate-180" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m6 9 6 6 6-6" />
                  </svg>
                </button>

                <div id="services-dropdown" class="hs-dropdown-menu transition-[opacity,margin] duration-[0.1ms] md:duration-[150ms] hs-dropdown-open:opacity-100 opacity-0 md:w-48 hidden z-10 dropdown-menu bg-blue-900 shadow-xl rounded-xl p-2 before:absolute top-full before:-top-5 before:start-0 before:w-full before:h-5">
                 
                  <div class="hs-dropdown relative [--strategy:static] md:[--strategy:absolute] [--adaptive:none] md:[--trigger:hover]">
                 

                    <div class="hs-dropdown-menu transition-[opacity,margin] duration-[0.1ms] md:duration-[150ms] hs-dropdown-open:opacity-100 opacity-0 md:w-48 hidden z-10 md:mt-2 dropdown-menu bg-blue-900 shadow-xl rounded-xl p-2 before:absolute before:-end-5 before:top-0 before:h-full before:w-5 top-0 end-full !mx-[10px]">
                      
                    </div>
                  </div>

                  
                 
                </div>
              </div>
            </div>
          </div>
          
          <!-- Right side buttons - modified to use flex-shrink-0 and default to align right -->
          <div class="flex flex-shrink-0 items-center space-x-3">
            <!-- Search button -->
            <button type="button" 
                    class="group inline-flex items-center gap-x-2 py-2.5 px-4 border border-transparent text-sm font-semibold bg-blue-800 text-white rounded-full hover:bg-blue-700 transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-800 transform hover:scale-105" 
                    id="searchToggle" 
                    aria-label="Search">
              <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
              </svg>
              <span class="hidden sm:inline">Search</span>
            </button>

            <!-- Authentication Button -->
            <?php
            if (!isset($_SESSION['user_id'])) {
                // Show login button if user is not logged in
            ?>
            <a class="group inline-flex items-center gap-x-2 py-2.5 px-4 border border-transparent text-sm font-semibold bg-blue-800 text-white rounded-full hover:bg-blue-700 transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-800 transform hover:scale-105" 
               href="/TheraCare/authentication/signup.php"
               aria-label="Sign Up or Login">
              <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="8.5" cy="7" r="4"></circle>
                <line x1="20" y1="8" x2="20" y2="14"></line>
                <line x1="23" y1="11" x2="17" y2="11"></line>
              </svg>
              <span class="hidden sm:inline">Sign Up / Login</span>
            </a>
            <?php
            } else {
                // Show logout option if user is logged in
            ?>
            <a href="/TheraCare/authentication/logout.php" 
               class="group inline-flex items-center gap-x-2 py-2.5 px-4 border border-transparent text-sm font-semibold bg-blue-800 text-white rounded-full hover:bg-blue-700 transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-800 transform hover:scale-105">
              <span class="hidden sm:inline">Logout</span>
              <svg class="w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                <polyline points="16 17 21 12 16 7"></polyline>
                <line x1="21" y1="12" x2="9" y2="12"></line>
              </svg>
            </a>
            <?php
            }
            ?>
            
            <!-- Mobile menu toggle button (only visible on small screens) -->
            <button type="button" class="md:hidden inline-flex items-center justify-center p-2 rounded-md text-white hover:text-accent-color focus:outline-none focus:ring-2 focus:ring-inset focus:ring-white" id="mobile-menu-toggle">
              <span class="sr-only">Open main menu</span>
              <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
              </svg>
            </button>
          </div>
        </div>
      </div>
    </div>
    
    <!-- Search overlay (hidden by default) -->
    <div id="searchOverlay" class="fixed inset-0 bg-blue-900 bg-opacity-90 z-50 flex items-center justify-center transform -translate-y-full transition-transform duration-300 ease-in-out">
      <button type="button" class="absolute top-4 right-4 text-white hover:text-gray-300" id="closeSearch" aria-label="Close search">
        <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M18 6 6 18" />
          <path d="m6 6 12 12" />
        </svg>
      </button>
      <div class="w-full max-w-3xl px-4">
        <div class="relative">
          <input type="text" class="w-full bg-transparent border-b-2 border-white text-white text-xl py-3 px-4 outline-none focus:border-accent-color placeholder-gray-300" placeholder="Search for treatments, therapists, etc." aria-label="Search input">
          <button type="submit" class="absolute right-4 top-3 text-white hover:text-accent-color" aria-label="Submit search">
            <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
          </button>
        </div>
        <div class="mt-8 flex flex-wrap gap-4">
          <p class="text-gray-300 mr-4">Popular searches:</p>
          <a href="#" class="px-3 py-1 bg-blue-800 text-white rounded-full hover:bg-blue-700 transition">Physical Therapy</a>
          <a href="#" class="px-3 py-1 bg-blue-800 text-white rounded-full hover:bg-blue-700 transition">Back Pain</a>
          <a href="#" class="px-3 py-1 bg-blue-800 text-white rounded-full hover:bg-blue-700 transition">Rehabilitation</a>
          <a href="#" class="px-3 py-1 bg-blue-800 text-white rounded-full hover:bg-blue-700 transition">Sports Injury</a>
        </div>
      </div>
    </div>
  </header>

  <script src="https://cdn.jsdelivr.net/npm/preline/dist/preline.min.js"></script>

  <!-- Enhanced JS INITIALIZATIONS -->
  <script>
    // Initialize components
    document.addEventListener('DOMContentLoaded', function() {
      // Text area auto-height function
      function textareaAutoHeight(el, offsetTop = 0) {
        el.style.height = 'auto';
        el.style.height = `${el.scrollHeight + offsetTop}px`;
      }

      // Apply to textareas
      (function () {
        const textareas = [
          '#hs-tac-message'
        ];

        textareas.forEach((el) => {
          const textarea = document.querySelector(el);
          if (textarea) {
            const overlay = textarea.closest('.hs-overlay');

            if (overlay) {
              const HSOverlay = window.HSOverlay;
              if (HSOverlay) {
                const { element } = HSOverlay.getInstance(overlay, true);
                if (element && element.on) {
                  element.on('open', () => textareaAutoHeight(textarea, 3));
                }
              }
            } else textareaAutoHeight(textarea, 3);

            textarea.addEventListener('input', () => {
              textareaAutoHeight(textarea, 3);
            });
          }
        });
      })();
      
      // Mobile menu toggle
      const mobileMenuToggle = document.getElementById('mobile-menu-toggle');
      const navbarCollapse = document.getElementById('navbar-collapse');
      
      if (mobileMenuToggle && navbarCollapse) {
        mobileMenuToggle.addEventListener('click', function() {
          navbarCollapse.classList.toggle('hidden');
          navbarCollapse.classList.toggle('mobile-active');
        });
      }
    
      
      // Search overlay functionality
      const searchToggle = document.getElementById('searchToggle');
      const searchOverlay = document.getElementById('searchOverlay');
      const closeSearch = document.getElementById('closeSearch');
      
      if (searchToggle && searchOverlay && closeSearch) {
        searchToggle.addEventListener('click', function() {
          searchOverlay.classList.remove('-translate-y-full');
          setTimeout(function() {
            const searchInput = searchOverlay.querySelector('input');
            if (searchInput) searchInput.focus();
          }, 300);
        });
        
        closeSearch.addEventListener('click', function() {
          searchOverlay.classList.add('-translate-y-full');
        });
        
        // Close search on escape key
        document.addEventListener('keydown', function(e) {
          if (e.key === 'Escape' && !searchOverlay.classList.contains('-translate-y-full')) {
            searchOverlay.classList.add('-translate-y-full');
          }
        });
      }
      
      // Scroll progress indicator
      const scrollIndicator = document.getElementById('scrollIndicator');
      if (scrollIndicator) {
        window.addEventListener('scroll', function() {
          const winScroll = document.body.scrollTop || document.documentElement.scrollTop;
          const height = document.documentElement.scrollHeight - document.documentElement.clientHeight;
          const scrolled = (winScroll / height) * 100;
          scrollIndicator.style.width = scrolled + '%';
        });
      }
      
      // Updated for the new layered navbar structure
      window.addEventListener('scroll', function() {
        const navbarContainer = document.querySelector('.navbar-container');
        const navbarGlow = document.querySelector('.navbar-glow');
        
        if (!navbarContainer || !navbarGlow) return;
        
        const scrollY = window.scrollY;
        
        if (scrollY > 50) {
          // Enhanced glow on scroll
          navbarGlow.style.boxShadow = '0 0 20px 2px rgba(96, 165, 250, 0.5)';
          navbarGlow.style.borderColor = 'rgba(255, 255, 255, 0.15)';
          navbarContainer.style.boxShadow = '0 10px 15px -3px rgba(0, 0, 0, 0.2), 0 4px 6px -2px rgba(0, 0, 0, 0.1)';
        } else {
          // Reset to original glow
          navbarGlow.style.boxShadow = '';
          navbarGlow.style.borderColor = '';
          navbarContainer.style.boxShadow = '0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05)';
        }
      });
      
      // Responsive adjustments based on screen size
      function handleResponsiveLayout() {
        const width = window.innerWidth;
        const navItems = document.querySelectorAll('.nav-item');
        
        // On smaller screens, add more compact styling
        if (width < 1024 && width >= 768) {
          navItems.forEach(item => {
            const svg = item.querySelector('svg');
            const text = item.textContent.trim();
            
            // Store original content for restoration
            if (!item.dataset.originalContent) {
              item.dataset.originalContent = item.innerHTML;
            }
            
            // If we're on a medium screen, just show the icon with tooltip
            if (svg && text) {
              item.innerHTML = '';
              item.appendChild(svg);
              item.title = text;
            }
          });
        } else {
          // Restore original content
          navItems.forEach(item => {
            if (item.dataset.originalContent) {
              item.innerHTML = item.dataset.originalContent;
            }
          });
        }
      }
      
      // Run on load and resize
      handleResponsiveLayout();
      window.addEventListener('resize', handleResponsiveLayout);

      // Standard dropdown functionality
      // For standard dropdowns
      const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
      
      dropdownToggles.forEach(toggle => {
        toggle.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          
          // Find the associated dropdown menu
          const dropdownMenu = this.nextElementSibling || 
                             this.parentElement.querySelector('.dropdown-menu');
          
          // Toggle the show class
          if (dropdownMenu) {
            dropdownMenu.classList.toggle('show');
          }
        });
      });
      
      // Close dropdowns when clicking outside
      document.addEventListener('click', function(e) {
        const dropdowns = document.querySelectorAll('.dropdown-menu.show, .user-dropdown-menu.show');
        dropdowns.forEach(dropdown => {
          if (!dropdown.contains(e.target) && 
              !e.target.classList.contains('dropdown-toggle') && 
              !e.target.classList.contains('user-dropdown-button')) {
            dropdown.classList.remove('show');
          }
        });
      });
      
      // Enhanced logo interactions with animated elements
      const logoHover = document.querySelector('.logo-hover');
      if (logoHover) {
        // Add enhanced hover interaction
        logoHover.addEventListener('mouseenter', () => {
          // Pause the continuous animations
          const bone = document.querySelector('.bone-icon');
          const logoText = document.querySelector('.logo-text');
          const logoSubtitle = document.querySelector('.logo-subtitle');
          
          if (bone) {
            bone.style.animationPlayState = 'paused';
            // Apply hover animation
            bone.style.transform = 'rotate(8deg) scale(1.1)';
            bone.style.transition = 'transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1)';
          }
          
          if (logoText) {
            logoText.style.animationPlayState = 'paused';
            logoText.style.fill = '#94c6ff';
            logoText.style.transition = 'fill 0.3s ease';
          }
          
          if (logoSubtitle) {
            logoSubtitle.style.animationPlayState = 'paused';
            logoSubtitle.style.opacity = '1';
          }
        });
        
        logoHover.addEventListener('mouseleave', () => {
          // Resume the animations
          const bone = document.querySelector('.bone-icon');
          const logoText = document.querySelector('.logo-text');
          const logoSubtitle = document.querySelector('.logo-subtitle');
          
          if (bone) {
            bone.style.transform = '';
            bone.style.transition = '';
            // Need a small delay before resuming animation to avoid jumps
            setTimeout(() => {
              bone.style.animationPlayState = 'running';
            }, 50);
          }
          
          if (logoText) {
            logoText.style.fill = '';
            logoText.style.transition = '';
            setTimeout(() => {
              logoText.style.animationPlayState = 'running';
            }, 50);
          }
          
          if (logoSubtitle) {
            logoSubtitle.style.opacity = '';
            setTimeout(() => {
              logoSubtitle.style.animationPlayState = 'running';
            }, 50);
          }
        });
      }
    });
  </script>
</body>
</html>