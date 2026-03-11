<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find Your Therapist | Thera Care </title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            DEFAULT: '#2563eb',
                            light: '#e9f0ff',
                            dark: '#1e40af'
                        },
                    },
                    fontFamily: {
                        poppins: ['Poppins', 'sans-serif'],
                        montserrat: ['Montserrat', 'sans-serif']
                    }
                }
            }
        }
    </script>
    <style>
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .animate-fade-in {
            animation: fadeIn 0.5s ease forwards;
            opacity: 0;
        }
        
        .therapist-card:nth-child(1) { animation-delay: 0.1s; }
        .therapist-card:nth-child(2) { animation-delay: 0.2s; }
        .therapist-card:nth-child(3) { animation-delay: 0.3s; }
        .therapist-card:nth-child(4) { animation-delay: 0.4s; }
    </style>
</head>
<?php include '../pages/navbar.php'; ?>
<body class="bg-slate-50 font-poppins text-slate-900 leading-relaxed">
    <!-- Hero Section -->
    <section class="relative py-24 md:py-32 text-center text-white overflow-hidden" style="background-image: linear-gradient(to bottom, rgba(14, 73, 145, 0.95) 0%, rgba(14, 73, 145, 0.85) 40%, rgba(14, 73, 145, 0.7) 70%, rgba(14, 73, 145, 0) 100%);">

        
        <div class="container mx-auto px-4 relative z-10">
            <span class="inline-block bg-white/20 text-white px-4 py-2 rounded-full text-sm font-medium mb-5 backdrop-blur-sm border border-white/10">
                <i class="fas fa-user-md mr-1"></i> Find Your Specialist
            </span>
            <h1 class="text-4xl md:text-5xl font-bold mb-6 text-white">Healthcare Professionals</h1>
            <p class="text-lg md:text-xl opacity-90 max-w-2xl mx-auto">Connect with our top-rated specialists who are dedicated to providing the highest quality care for your health needs.</p>
        </div>
    </section>

    <!-- Filter Section -->
    <div class="container mx-auto px-4 relative -mt-20 z-20 max-w-4xl">
        <div class="bg-white rounded-2xl shadow-lg p-6 md:p-8 flex flex-col items-center gap-6 border border-blue-600/5">
            <div class="flex flex-wrap justify-center gap-3 w-full">
                <button class="px-6 py-3 bg-blue-600 text-white rounded-full text-sm font-medium transition hover:-translate-y-1 shadow-md shadow-blue-600/20">All Specialties</button>
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Orthopedic</button>
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Vestibular</button>
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Hand</button>
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Sports</button>
            </div>
            <div class="flex flex-wrap justify-center gap-3 w-full">
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Neurological</button>
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Geriatric</button>
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Cardiopulmonary</button>
                <button class="px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1">Oncologic</button>
            </div>
            <div class="flex items-center gap-4 pt-4 border-t border-slate-200 w-full max-w-md justify-center">
                <span class="font-medium">Sort by:</span>
                <select class="px-6 py-3 bg-white border border-slate-200 rounded-full text-sm font-medium w-48 appearance-none bg-no-repeat bg-right-4 focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-600" style="background-image: url('data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2216%22 height=%2216%22 viewBox=%220 0 24 24%22 fill=%22none%22 stroke=%22%2364748b%22 stroke-width=%222%22 stroke-linecap=%22round%22 stroke-linejoin=%22round%22%3E%3Cpath d=%22M6 9l6 6 6-6%22/%3E%3C/svg%3E'); background-position: right 15px center;">
                    <option value="relevance">Relevance</option>
                    <option value="rating">Rating</option>
                    <option value="name-asc">Name A-Z</option>
                    <option value="name-desc">Name Z-A</option>
                </select>
            </div>
        </div>
    </div>

    <?php include 'therapists_cards.php'; ?>

    <!-- Scroll to top button -->
    <div class="fixed bottom-5 right-5 w-12 h-12 bg-blue-600 text-white rounded-full flex items-center justify-center cursor-pointer shadow-lg shadow-blue-600/30 opacity-0 invisible transition-all duration-300 hover:bg-blue-700 hover:-translate-y-1 z-50" id="scrollToTop">
        <i class="fas fa-arrow-up"></i>
    </div>

    <script>
        // Show/hide scroll to top button
        window.addEventListener('scroll', function() {
            const scrollButton = document.getElementById('scrollToTop');
            if (window.scrollY > 300) {
                scrollButton.classList.add('opacity-100');
                scrollButton.classList.add('visible');
                scrollButton.classList.remove('opacity-0');
                scrollButton.classList.remove('invisible');
            } else {
                scrollButton.classList.remove('opacity-100');
                scrollButton.classList.remove('visible');
                scrollButton.classList.add('opacity-0');
                scrollButton.classList.add('invisible');
            }
        });
        
        // Scroll to top when button is clicked
        document.getElementById('scrollToTop').addEventListener('click', function() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        });
        
        // Simple filter functionality
        document.querySelectorAll('.filter-section button').forEach(button => {
            button.addEventListener('click', function() {
                // Remove active class from all filters
                document.querySelectorAll('.filter-section button').forEach(btn => {
                    btn.classList.remove('bg-blue-600', 'text-white');
                    btn.classList.add('bg-white', 'text-slate-800');
                });
                
                // Add active class to clicked filter
                this.classList.remove('bg-white', 'text-slate-800');
                this.classList.add('bg-blue-600', 'text-white');
            });
        });
        // Define therapist data with their specialties
const therapists = [
    {
        id: 1,
        name: "Dr. Sarah Johnson",
        specialty: "Cardiopulmonary",
        rating: 4.8,
        reviews: 124,
        available: true,
        element: null // Will store DOM reference
    },
    {
        id: 2,
        name: "Dr. Michael Chen",
        specialty: "Orthopedic",
        rating: 4.9,
        reviews: 187,
        available: true,
        element: null
    },
    {
        id: 3,
        name: "Dr. Jennifer Williams",
        specialty: "Neurological",
        rating: 4.7,
        reviews: 93,
        available: false,
        element: null
    },
    {
        id: 9,
        name: "Dr. Margaret Thompson",
        specialty: "Geriatric",
        rating: 4.6,
        reviews: 108,
        available: true,
        element: null
    }
];

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    // Store references to DOM elements
    const therapistCards = document.querySelectorAll('.therapist-card');
    const filterButtons = document.querySelectorAll('.container .bg-white button');
    const sortSelect = document.querySelector('select');
    const therapistContainer = document.querySelector('main .grid');
    
    // Map DOM elements to therapist data for easy reference
    therapistCards.forEach((card, index) => {
        if (index < therapists.length) {
            therapists[index].element = card;
        }
    });
    
    // Add click event to all specialty filter buttons
    filterButtons.forEach(button => {
        button.addEventListener('click', function() {
            // Update button styles
            filterButtons.forEach(btn => {
                btn.classList.remove('bg-blue-600', 'text-white', 'shadow-md', 'shadow-blue-600/20');
                btn.classList.add('bg-white', 'text-slate-800');
            });
            
            this.classList.remove('bg-white', 'text-slate-800');
            this.classList.add('bg-blue-600', 'text-white', 'shadow-md', 'shadow-blue-600/20');
            
            // Get selected specialty
            const specialty = this.textContent.trim();
            
            // Filter the doctors
            filterTherapists(specialty);
        });
    });
    
    // Add change event to sort dropdown
    sortSelect.addEventListener('change', function() {
        const sortValue = this.value;
        sortTherapists(sortValue);
    });
    
    // Function to filter doctors by specialty
    function filterTherapists(specialty) {
        // If "All Specialties" is selected, show all doctors
        if (specialty === "All Specialties") {
            therapists.forEach(therapist => {
                therapist.element.classList.remove('hidden');
                // Restart animation effect
                therapist.element.style.animation = 'none';
                setTimeout(() => {
                    therapist.element.style.animation = '';
                }, 10);
            });
            return;
        }
        
        // Otherwise filter by specialty
        therapists.forEach(t => {
            if (t.specialty === specialty) {
                t.element.classList.remove('hidden');
                // Restart animation effect
                t.element.style.animation = 'none';
                setTimeout(() => {
                    t.element.style.animation = '';
                }, 10);
            } else {
                t.element.classList.add('hidden');
            }
        });
        
        // If no doctors match, show a message
        const visibleTherapists = therapists.filter(d => d.specialty === specialty);
        if (visibleTherapists.length === 0) {
            // Create "no results" element if not exists
            let noResults = document.getElementById('no-results');
            if (!noResults) {
                noResults = document.createElement('div');
                noResults.id = 'no-results';
                noResults.className = 'col-span-full text-center py-12';
                noResults.innerHTML = `
                    <div class="mx-auto w-24 h-24 text-slate-300 mb-4">
                        <i class="fas fa-search text-5xl"></i>
                    </div>
                    <h3 class="text-xl font-semibold text-slate-800 mb-2">No Therapists found</h3>
                    <p class="text-slate-500">We couldn't find any doctors with the selected specialty.</p>
                `;
                therapistContainer.appendChild(noResults);
            } else {
                noResults.classList.remove('hidden');
            }
        } else {
            // Hide "no results" message if it exists
            const noResults = document.getElementById('no-results');
            if (noResults) {
                noResults.classList.add('hidden');
            }
        }
    }
    
    // Function to sort therapists
    function sortTherapists(sortBy) {
        // Remove all therapist cards from the container
        therapists.forEach(t => {
            if (t.element && t.element.parentNode) {
                t.element.remove();
            }
        });
        
        // Sort the therapists array
        let sortedTherapists = [...therapists];
        
        switch(sortBy) {
            case 'rating':
                sortedTherapists.sort((a, b) => b.rating - a.rating);
                break;
            case 'name-asc':
                sortedTherapists.sort((a, b) => a.name.localeCompare(b.name));
                break;
            case 'name-desc':
                sortedTherapists.sort((a, b) => b.name.localeCompare(a.name));
                break;
            case 'relevance':
            default:
                // For relevance, prioritize available therapists
                sortedTherapists.sort((a, b) => {
                    if (a.available === b.available) return 0;
                    return a.available ? -1 : 1;
                });
                break;
        }
        
        // Add sorted doctor cards back to the container
        if (therapistContainer) {
            sortedTherapists.forEach(t => {
                if (t.element && !t.element.classList.contains('hidden')) {
                    therapistContainer.appendChild(t.element);
                }
            });
        }
    }
    
    // Initialize the page with default sorting
    sortTherapists('relevance');
});
// Function to initialize dynamic filters based on therapist data
function initializeDynamicFilters() {
    // Reference to filter buttons container
    const filterContainer = document.querySelector('.container .flex-wrap:first-child');
    const secondFilterContainer = document.querySelector('.container .flex-wrap:nth-child(2)');
    
    if (!filterContainer || !secondFilterContainer) {
        console.error("Filter containers not found");
        return;
    }
    
    // Clear existing filter buttons except "All Specialties"
    const allSpecialtiesButton = filterContainer.querySelector("button");
    if (allSpecialtiesButton) {
        filterContainer.innerHTML = '';
        filterContainer.appendChild(allSpecialtiesButton);
    }
    secondFilterContainer.innerHTML = '';
    
    // Create a set to store unique specializations
    const specializations = new Set();
    
    // Collect all specializations from therapist data
    if (typeof therapistsData !== 'undefined') {
        Object.values(therapistsData).forEach(therapist => {
            if (therapist.specialization) {
                // Extract simple name (without "Physical Therapy")
                let simpleName = therapist.specialization.replace('Physical Therapy', '').trim();
                if (!simpleName) simpleName = therapist.specialization;
                specializations.add(simpleName);
            }
        });
    } else if (typeof therapists !== 'undefined') {
        // If using the therapists array from the original code
        therapists.forEach(doc => {
            if (doc.specialty) {
                specializations.add(doc.specialty);
            }
        });
    }
    
    // Convert set to array and sort alphabetically
    const sortedSpecializations = Array.from(specializations).sort();
    
    // Split specializations between the two containers
    const halfLength = Math.ceil(sortedSpecializations.length / 2);
    
    // Add first half to first container
    sortedSpecializations.slice(0, halfLength).forEach(specialty => {
        const button = document.createElement('button');
        button.className = 'px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1';
        button.textContent = specialty;
        button.addEventListener('click', function() {
            filterTherapists(this.textContent.trim());
        });
        filterContainer.appendChild(button);
    });
    
    // Add second half to second container
    sortedSpecializations.slice(halfLength).forEach(specialty => {
        const button = document.createElement('button');
        button.className = 'px-6 py-3 bg-white text-slate-800 border border-slate-200 rounded-full text-sm font-medium transition hover:border-blue-600 hover:bg-blue-50 hover:-translate-y-1';
        button.textContent = specialty;
        button.addEventListener('click', function() {
            filterTherapists(this.textContent.trim());
        });
        secondFilterContainer.appendChild(button);
    });
    
    // Make sure the "All Specialties" button has the correct event listener
    if (allSpecialtiesButton) {
        allSpecialtiesButton.addEventListener('click', function() {
            filterTherapists("All Specialties");
        });
    }
}

// Function to filter therapists by specialty
function filterTherapists(specialty) {
    // Update button styles
    const filterButtons = document.querySelectorAll('.container button');
    filterButtons.forEach(btn => {
        btn.classList.remove('bg-blue-600', 'text-white', 'shadow-md', 'shadow-blue-600/20');
        btn.classList.add('bg-white', 'text-slate-800');
    });
    
    // Find and style the selected button
    const selectedButton = Array.from(filterButtons).find(btn => btn.textContent.trim() === specialty);
    if (selectedButton) {
        selectedButton.classList.remove('bg-white', 'text-slate-800');
        selectedButton.classList.add('bg-blue-600', 'text-white', 'shadow-md', 'shadow-blue-600/20');
    }
    
    // Get all therapist cards
    const therapistCards = document.querySelectorAll('.therapist-card, .doctor-card');
    if (!therapistCards.length) {
        console.warn("No therapist cards found with class 'therapist-card' or 'doctor-card'");
        return;
    }
    
    // If "All Specialties" is selected, show all therapists
    if (specialty === "All Specialties") {
        therapistCards.forEach(card => {
            card.classList.remove('hidden');
            // Restart animation effect
            card.style.animation = 'none';
            setTimeout(() => {
                card.style.animation = '';
            }, 10);
        });
        
        // Hide "no results" message if it exists
        const noResults = document.getElementById('no-results');
        if (noResults) {
            noResults.classList.add('hidden');
        }
        return;
    }
    
    // Keep track of whether any therapists match the filter
    let foundMatch = false;
    
    // Filter cards based on the specialty text in their content
    therapistCards.forEach(card => {
        // Look for specialty text in the card
        const cardSpecialty = card.querySelector('.bg-purple-100, .bg-cyan-100, .bg-pink-100, .bg-orange-100, .bg-green-100, .bg-blue-100, .bg-indigo-100, .bg-rose-100, .bg-amber-100, .bg-teal-100');
        const hasMatch = cardSpecialty && cardSpecialty.textContent.trim() === specialty;
        
        if (hasMatch) {
            card.classList.remove('hidden');
            // Restart animation
            card.style.animation = 'none';
            setTimeout(() => {
                card.style.animation = '';
            }, 10);
            foundMatch = true;
        } else {
            card.classList.add('hidden');
        }
    });
    
    // Get the container for therapist cards
    const therapistContainer = therapistCards.length > 0 ? therapistCards[0].parentElement : null;
    
    // Show "no results" message if no matches found
    if (!foundMatch && therapistContainer) {
        // Check if "no results" element exists
        let noResults = document.getElementById('no-results');
        if (!noResults) {
            // Create "no results" element
            noResults = document.createElement('div');
            noResults.id = 'no-results';
            noResults.className = 'col-span-full text-center py-12';
            noResults.innerHTML = `
                <div class="mx-auto w-24 h-24 text-slate-300 mb-4">
                    <i class="fas fa-search text-5xl"></i>
                </div>
                <h3 class="text-xl font-semibold text-slate-800 mb-2">No Therapists found</h3>
                <p class="text-slate-500">We couldn't find any therapists with the selected specialty.</p>
            `;
            therapistContainer.appendChild(noResults);
        } else {
            noResults.classList.remove('hidden');
        }
    } else {
        // Hide "no results" message if it exists
        const noResults = document.getElementById('no-results');
        if (noResults) {
            noResults.classList.add('hidden');
        }
    }
}

// Initialize the dynamic filters when the DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    // Call the initialization function
    initializeDynamicFilters();
    
    // Call filterTherapists with "All Specialties" to ensure everything is visible by default
    setTimeout(() => {
        filterTherapists("All Specialties");
    }, 100);
});
    </script>
</body>
</html>