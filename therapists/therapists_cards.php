<?php
// Database connection - reuse shared config
if (isset($conn) && !$conn->connect_error) {
    // reuse existing $conn from parent include
} else {
    include_once __DIR__ . '/../authentication/config.php';
    if (!isset($conn) || $conn->connect_error) {
        $conn = new mysqli('localhost', 'root', '', 'theracare');
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
    }
}

// Fetch therapists from database
$sql = "SELECT t.id, t.first_name, t.last_name, t.specialization, t.status, 
               t.consultation_fee, t.notes, t.phone_number, t.email
        FROM therapists t 
        ORDER BY t.id";
$result = $conn->query($sql);

// Store therapist data in an array for JavaScript access
$therapistsData = [];

// Function to get image path (use initials if not available)
function getTherapistImagePath($therapist_id, $first_name, $last_name) {    
    // First, normalize names for case-insensitive comparison
    $normalized_first = strtolower(trim($first_name));
    $normalized_last = strtolower(trim($last_name));
    
    // Direct paths for specific people - now using case-insensitive comparison
    if ($normalized_first === 'nicole' && $normalized_last === 'ednilan') {
        return "../images/nicole.png";
    }
    
    if ($normalized_first === 'cj' && $normalized_last === 'juerba') {
        return "../images/cj.png";
    }
    
    // Web path for other images
    $web_path = "../images/";
    
    // For other therapists, check if image exists
    $image_filename = strtolower($first_name) . ".png";
    $full_path = $web_path . $image_filename;
    
    // Check if file exists on server (comment out this check if causing issues)
    // If image doesn't exist, generate SVG with initials
    if (!file_exists($_SERVER['DOCUMENT_ROOT'] . '/theracare/images/' . $image_filename)) {
        // Get first letters of first and last name
        $firstInitial = substr($first_name, 0, 1);
        $lastInitial = substr($last_name, 0, 1);
        $initials = strtoupper($firstInitial . $lastInitial);
        
        // Generate a consistent background color based on name
        $colorIndex = (ord($firstInitial) + ord($lastInitial)) % 5;
        $bgColors = ['6366f1', '8b5cf6', 'ec4899', '14b8a6', 'f97316']; // indigo, purple, pink, teal, orange
        $bgColor = $bgColors[$colorIndex];
        
        // Create data URI for SVG
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 230" width="400" height="230">';
        $svg .= '<rect width="400" height="230" fill="#'.$bgColor.'" />';
        $svg .= '<text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" font-family="Arial, sans-serif" font-size="80" font-weight="bold" fill="white">'.$initials.'</text>';
        $svg .= '</svg>';
        
        // Return data URI
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
    
    // Return the web path for the image
    return $full_path;
}
// Function to get specialization color classes
function getSpecializationColor($specialization) {
    $colors = [
        'Orthopedic Physical Therapy' => 'purple',
        'Neurological Physical Therapy' => 'cyan',
        'Pediatric Physical Therapy' => 'pink',
        'Geriatric Physical Therapy' => 'orange',
        'Sports Physical Therapy' => 'green',
        'Cardiopulmonary Physical Therapy' => 'blue',
        'Vestibular Rehabilitation' => 'indigo',
        'Pelvic Floor Physical Therapy' => 'rose',
        'Oncologic Physical Therapy' => 'amber',
        'Hand Therapy' => 'teal'
    ];
    
    return $colors[$specialization] ?? 'blue';
}

// Function to get therapist description based on specialization
function getTherapistDescription($specialization) {
    $descriptions = [
        'Orthopedic Physical Therapy' => 'Expert in sports injuries, joint replacements, and post-surgical rehabilitation with advanced certifications in manual therapy.',
        'Neurological Physical Therapy' => 'Specializes in stroke recovery, balance disorders, and neuro rehabilitation with comprehensive approach to patient care.',
        'Pediatric Physical Therapy' => 'Dedicated to helping children with developmental delays, genetic disorders, and injuries achieve their full potential.',
        'Geriatric Physical Therapy' => 'Dedicated to improving mobility and quality of life in older adults, with expertise in fall prevention and aging-related conditions.',
        'Sports Physical Therapy' => 'Specializes in treating athletes of all levels, focusing on injury prevention, performance enhancement, and return-to-sport rehab.',
        'Cardiopulmonary Physical Therapy' => 'Specialized in pulmonary rehabilitation and cardiac care with over 15 years of experience treating heart and lung conditions.',
        'Vestibular Rehabilitation' => 'Expert in treating vertigo, dizziness, and balance disorders with evidence-based vestibular rehabilitation techniques.',
        'Pelvic Floor Physical Therapy' => 'Specializes in pelvic health conditions, providing compassionate care for both men and women with pelvic dysfunction.',
        'Oncologic Physical Therapy' => 'Dedicated to helping cancer patients improve function, reduce pain, and enhance quality of life during and after treatment.',
        'Hand Therapy' => 'Certified hand specialist with extensive experience treating complex hand injuries, arthritis, and post-surgical rehabilitation.'
    ];
    
    return $descriptions[$specialization] ?? 'Experienced physical therapist dedicated to patient-centered care with a focus on evidence-based treatment approaches.';
}

// Function to fetch actual reviews and rating from the database
// Note: Currently a placeholder function since your DB doesn't have a reviews table yet
function getTherapistReviews($therapist_id) {
    // Here you would normally query a reviews table
    // For now, we'll return sample data based on the therapist ID
    $ratings = [
        1 => ['rating' => 4.8, 'count' => 124],
        2 => ['rating' => 4.9, 'count' => 187],
        3 => ['rating' => 4.7, 'count' => 93]
    ];
    
    return $ratings[$therapist_id] ?? ['rating' => 4.7, 'count' => rand(50, 200)];
}

// Generate education and certifications for demo purposes
function getTherapistEducation($specialization) {
    $degrees = [
        'Orthopedic Physical Therapy' => ['Doctor of Physical Therapy (DPT), University of Health Sciences', 'Board Certified Orthopedic Clinical Specialist (OCS)', 'Certified in Manual Therapy (CMPT)'],
        'Neurological Physical Therapy' => ['Doctor of Physical Therapy (DPT), State Medical University', 'Neurologic Clinical Specialist (NCS)', 'Certified in Vestibular Rehabilitation'],
        'Pediatric Physical Therapy' => ['Master of Physical Therapy, Children\'s Specialty Institute', 'Pediatric Clinical Specialist (PCS)', 'Certified in Pediatric Developmental Therapy'],
        'Geriatric Physical Therapy' => ['Doctor of Physical Therapy, Elder Care University', 'Geriatric Clinical Specialist (GCS)', 'Certified in Fall Prevention and Balance Training'],
        'Sports Physical Therapy' => ['Doctor of Physical Therapy, Sports Medicine Institute', 'Sports Clinical Specialist (SCS)', 'Certified Strength and Conditioning Specialist (CSCS)'],
        'Cardiopulmonary Physical Therapy' => ['Doctor of Physical Therapy, Cardiac Care University', 'Cardiovascular and Pulmonary Clinical Specialist (CCS)', 'Advanced Cardiac Life Support (ACLS) Certified'],
        'Vestibular Rehabilitation' => ['Doctor of Physical Therapy, Balance Disorders Institute', 'Certified Vestibular Rehabilitation Therapist', 'Advanced Certification in Dizziness Management'],
        'Pelvic Floor Physical Therapy' => ['Doctor of Physical Therapy, Women\'s Health University', 'Pelvic Rehabilitation Practitioner Certification (PRPC)', 'Women\'s Health Clinical Specialist (WCS)'],
        'Oncologic Physical Therapy' => ['Doctor of Physical Therapy, Oncology Center', 'Certified Lymphedema Therapist (CLT)', 'Oncology Clinical Specialist'],
        'Hand Therapy' => ['Master of Physical Therapy, Hand Rehabilitation Institute', 'Certified Hand Therapist (CHT)', 'Advanced Upper Extremity Certification']
    ];
    
    return $degrees[$specialization] ?? ['Doctor of Physical Therapy (DPT)', 'Licensed Physical Therapist', 'Continuing Education in Evidence-Based Practice'];
}

// Generate sample reviews for demo purposes
function getTherapistReviewSamples() {
    $reviews = [
        ['name' => 'John M.', 'rating' => 5, 'date' => '2 months ago', 'content' => 'Excellent therapist! Helped me recover from my knee surgery much faster than expected. Very knowledgeable and supportive throughout the whole process.'],
        ['name' => 'Sarah L.', 'rating' => 5, 'date' => '3 weeks ago', 'content' => 'I was suffering from chronic back pain for years. After just a few sessions, I noticed significant improvement. The therapist really listens and develops a personalized plan.'],
        ['name' => 'Robert K.', 'rating' => 4, 'date' => '1 month ago', 'content' => 'Professional, punctual, and effective. My shoulder mobility has improved dramatically. Highly recommended for sports injuries.']
    ];
    
    return $reviews;
}

// Generate tags for specializations
function getSpecializationTags($specialization) {
    $tags = [
        'Orthopedic Physical Therapy' => ['Joint Pain', 'Post-Surgery Rehab', 'Sports Injuries', 'Arthritis Management'],
        'Neurological Physical Therapy' => ['Stroke Recovery', 'Balance Disorders', 'Parkinson\'s', 'Multiple Sclerosis'],
        'Pediatric Physical Therapy' => ['Developmental Delays', 'Cerebral Palsy', 'Sensory Processing', 'Genetic Disorders'],
        'Geriatric Physical Therapy' => ['Fall Prevention', 'Balance Training', 'Arthritis', 'Osteoporosis'],
        'Sports Physical Therapy' => ['Athletic Injuries', 'Performance Enhancement', 'ACL Rehab', 'Rotator Cuff'],
        'Cardiopulmonary Physical Therapy' => ['Cardiac Rehab', 'COPD', 'Pulmonary Rehabilitation', 'Heart Failure'],
        'Vestibular Rehabilitation' => ['Vertigo', 'BPPV', 'Dizziness', 'Balance Disorders'],
        'Pelvic Floor Physical Therapy' => ['Incontinence', 'Pelvic Pain', 'Pre/Post Natal', 'Core Strengthening'],
        'Oncologic Physical Therapy' => ['Cancer Rehab', 'Lymphedema', 'Fatigue Management', 'Scar Tissue'],
        'Hand Therapy' => ['Carpal Tunnel', 'Hand Injuries', 'Arthritis', 'Post-Surgical Rehab']
    ];
    
    return $tags[$specialization] ?? ['Physical Therapy', 'Rehabilitation', 'Pain Management', 'Mobility'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TheraCare - Physical Therapists</title>
    <!-- You might need to include your CSS files here -->
</head>
<body>
    <!-- Main Content -->
    <main class="container mx-auto px-4 py-16">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 md:gap-8">
            <?php if ($result->num_rows > 0): ?>
                <?php while($therapist = $result->fetch_assoc()): 
                    // Get therapist details
                    $therapist_id = $therapist['id'];
                    $first_name = $therapist['first_name'] ?? 'Dr.';
                    $last_name = $therapist['last_name'] ?? 'Therapist';
                    $full_name = $first_name . ' ' . $last_name;
                    $specialization = $therapist['specialization'];
                    $status = $therapist['status'] ?? 'Available';
                    $fee = $therapist['consultation_fee'] ?? '1000';
                    $notes = $therapist['notes'] ?? '';
                    $email = $therapist['email'] ?? '';
                    $phone = $therapist['phone_number'] ?? '';
                    
                    // Get color for status
                    $status_color = ($status == 'Available') ? 'green' : 'red';
                    
                    // Get specialization color
                    $spec_color = getSpecializationColor($specialization);
                    
                    // Get reviews data
                    $reviews = getTherapistReviews($therapist_id);
                    $rating = $reviews['rating'];
                    $review_count = $reviews['count'];
                    
                    // Get description
                    $description = getTherapistDescription($specialization);
                    
                    // Get image
                    $image_path = getTherapistImagePath($therapist_id, $first_name, $last_name);
                    
                    // Get education and certifications
                    $education = getTherapistEducation($specialization);
                    
                    // Get review samples
                    $review_samples = getTherapistReviewSamples();
                    
                    // Get specialization tags
                    $tags = getSpecializationTags($specialization);
                    
                    // Store therapist data for JavaScript
                    $therapistsData[$therapist_id] = [
                        'id' => $therapist_id,
                        'full_name' => $full_name,
                        'specialization' => $specialization,
                        'status' => $status,
                        'status_color' => $status_color,
                        'spec_color' => $spec_color,
                        'rating' => $rating,
                        'review_count' => $review_count,
                        'description' => $description,
                        'image_path' => $image_path,
                        'fee' => $fee,
                        'email' => $email,
                        'phone' => $phone,
                        'education' => $education,
                        'reviews' => $review_samples,
                        'tags' => $tags
                    ];
                ?>
                <!-- Doctor Card -->
                <div class="doctor-card bg-white rounded-2xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden cursor-pointer hover:-translate-y-2 animate-fade-in border border-slate-100 flex flex-col">
                    <div class="relative h-56 overflow-hidden">
                        <img src="<?php echo $image_path; ?>" alt="<?php echo $full_name; ?>" class="w-full h-full object-cover transition-transform duration-500 hover:scale-105">
                        <div class="absolute inset-0 bg-gradient-to-b from-transparent to-blue-600/70 opacity-0 hover:opacity-100 transition-opacity duration-300"></div>
                        <div class="absolute top-4 right-4 bg-<?php echo $status_color; ?>-500/10 text-<?php echo $status_color; ?>-600 px-3 py-1.5 rounded-full text-xs font-semibold flex items-center gap-1.5 shadow-sm border border-<?php echo $status_color; ?>-500/20">
                            <div class="w-2 h-2 rounded-full bg-<?php echo $status_color; ?>-500 shadow-sm shadow-<?php echo $status_color; ?>-500/50"></div>
                            <?php echo $status; ?>
                        </div>
                    </div>
                    <div class="p-6 flex flex-col flex-grow">
                        <h3 class="text-xl font-semibold text-slate-900 mb-1.5"><?php echo $full_name; ?></h3>
                        <p class="inline-block bg-<?php echo $spec_color; ?>-100 text-<?php echo $spec_color; ?>-700 px-3.5 py-1 rounded-full text-sm font-semibold mb-3 w-fit">
                            <?php 
                            // Display a shortened version of the specialization
                            $short_spec = str_replace('Physical Therapy', '', $specialization);
                            $short_spec = trim($short_spec) ?: $specialization;
                            echo $short_spec; 
                            ?>
                        </p>
                        <div class="flex items-center gap-1.5 mb-3">
                            <span class="text-amber-400">★★★★★</span>
                            <span class="font-semibold text-slate-900"><?php echo $rating; ?></span>
                            <span class="text-xs text-slate-500">(<?php echo $review_count; ?> reviews)</span>
                        </div>
                        <p class="text-slate-600 mb-5 text-sm leading-relaxed"><?php echo $description; ?></p>
                        <a href="javascript:void(0);" class="open-doctor-modal mt-auto block bg-blue-50 hover:bg-blue-600 text-blue-600 hover:text-white font-semibold px-5 py-3 rounded-lg text-center text-sm transition-all duration-300 border border-blue-100 hover:shadow-md hover:shadow-blue-600/20 hover:-translate-y-1" data-therapist-id="<?php echo $therapist_id; ?>">View Details</a>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="col-span-3 text-center p-8">
                    <h3 class="text-xl font-semibold text-slate-900">No therapists found</h3>
                    <p class="text-slate-600 mt-2">Please check back later or contact us for assistance.</p>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Doctor Modal -->
    <div id="doctorModal" class="fixed inset-0 bg-slate-800/60 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl max-w-4xl w-full max-h-[90vh] overflow-hidden relative animate-fade-in">
            <!-- Close button -->
            <button id="closeModal" class="absolute top-4 right-4 bg-white/90 hover:bg-slate-100 p-2 rounded-full text-slate-600 hover:text-slate-900 transition-all z-10">
                <i class="fas fa-times"></i>
            </button>
            
            <!-- Doctor profile header - Redesigned for better image proportion -->
            <div class="flex flex-col md:flex-row h-auto md:h-64">
                <!-- Doctor image container - More proportional space -->
                <div class="relative w-full md:w-1/3 h-64 overflow-hidden">
                    <img id="modalDoctorImage" src="/TheraCare/images/doctor.png" alt="Doctor profile" class="w-full h-full object-cover object-center" onerror="this.src='/TheraCare/images/doctor.png'">
                </div>
                
                <!-- Doctor info header -->
                <div class="relative w-full md:w-2/3 bg-blue-600 h-auto md:h-64 p-6 text-white flex flex-col justify-end">
                    <div class="absolute inset-0 bg-gradient-to-r from-blue-600/90 to-blue-600"></div>
                    <div class="relative z-10">
                        <span id="modalDoctorSpecialty" class="inline-block bg-white/20 px-4 py-2 rounded-full text-sm font-medium mb-3 backdrop-blur-sm border border-white/10">Specialty</span>
                        <h2 id="modalDoctorName" class="text-3xl font-bold mb-1">Doctor Name</h2>
                        <div class="flex items-center gap-1.5 mb-2">
                            <span class="text-amber-300">★★★★★</span>
                            <span id="modalDoctorRating" class="font-semibold">0.0</span>
                            <span id="modalDoctorReviews" class="text-sm text-white/80">(0 reviews)</span>
                        </div>
                        <!-- Added status badge to header -->
                        <div id="modalDoctorStatus" class="inline-flex items-center gap-1.5 bg-white/20 px-3 py-1 rounded-full text-sm font-medium backdrop-blur-sm border border-white/10">
                            <div class="w-2 h-2 rounded-full"></div>
                            <span>Status</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Doctor details -->
            <div class="p-6 md:p-8 overflow-y-auto max-h-[calc(90vh-16rem)]">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <!-- Left column - Info -->
                    <div class="md:col-span-2 space-y-6">
                        <div>
                            <h3 class="font-semibold text-lg text-slate-900 mb-3">About</h3>
                            <p id="modalDoctorBio" class="text-slate-600 leading-relaxed">Loading doctor information...</p>
                        </div>
                        
                        <!-- Contact Information Section -->
                        <div>
                            <h3 class="font-semibold text-lg text-slate-900 mb-3">Contact Information</h3>
                            <div class="space-y-2">
                                <div id="modalDoctorEmail" class="flex items-center gap-2 text-slate-600">
                                    <i class="fas fa-envelope text-blue-500"></i>
                                    <span>email@example.com</span>
                                </div>
                                <div id="modalDoctorPhone" class="flex items-center gap-2 text-slate-600">
                                    <i class="fas fa-phone text-blue-500"></i>
                                    <span>+1234567890</span>
                                </div>
                            </div>
                        </div>
                        
                        <div>
                            <h3 class="font-semibold text-lg text-slate-900 mb-3">Specialization</h3>
                            <div id="modalDoctorTags" class="flex flex-wrap gap-2">
                                <!-- Tags will be added dynamically -->
                            </div>
                        </div>
                        
                        <div>
                            <h3 class="font-semibold text-lg text-slate-900 mb-3">Education & Certifications</h3>
                            <ul id="modalDoctorEducation" class="space-y-3 text-slate-600">
                                <!-- Education items will be added dynamically -->
                            </ul>
                        </div>
                        
                        <div class="pt-4 border-t border-slate-200">
                            <h3 class="font-semibold text-lg text-slate-900 mb-4">Patient Reviews</h3>
                            <div id="modalDoctorReviewsList" class="space-y-4">
                                <!-- Reviews will be added dynamically -->
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right column - Dynamic content based on login status and therapist availability -->
                    <div id="bookingSection" class="bg-blue-50 rounded-xl p-5 border border-blue-100 h-fit">
                        <!-- This content will be dynamically populated based on therapist availability -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript for modal functionality -->
    <script>
        // Store all therapist data in JavaScript
        const therapistsData = <?php echo json_encode($therapistsData); ?>;
        
        document.addEventListener('DOMContentLoaded', function() {
            // Handle opening the doctor modal and setting the therapist_id
            const openModalButtons = document.querySelectorAll('.open-doctor-modal');
            if (openModalButtons) {
                openModalButtons.forEach(button => {
                    button.addEventListener('click', function() {
                        const therapistId = this.getAttribute('data-therapist-id');
                        openDoctorModal(therapistId);
                    });
                });
            }
            
            // Close modal handler
            const closeModal = document.getElementById('closeModal');
            if (closeModal) {
                closeModal.addEventListener('click', function() {
                    document.getElementById('doctorModal').classList.add('hidden');
                });
            }
        });

        // Function to redirect to booking page with therapist ID
        function redirectToBooking() {
            const therapistId = document.getElementById('therapist_id').value;
            if (therapistId) {
                window.location.href = '/TheraCare/patients/booking.php?therapist_id=' + therapistId;
            } else {
                alert('Therapist information is missing. Please try again.');
            }
        }

        // Function to open doctor modal
        function openDoctorModal(therapistId) {
            // Get therapist data from our JavaScript object
            const data = therapistsData[therapistId];
            
            if (data) {
                // Update modal with doctor information
                document.getElementById('modalDoctorName').textContent = data.full_name;
                document.getElementById('modalDoctorSpecialty').textContent = data.specialization;
                document.getElementById('modalDoctorImage').src = data.image_path;
                document.getElementById('modalDoctorRating').textContent = data.rating;
                document.getElementById('modalDoctorReviews').textContent = `(${data.review_count} reviews)`;
                document.getElementById('modalDoctorBio').textContent = data.description;
                
                // Update email and phone
                document.getElementById('modalDoctorEmail').querySelector('span').textContent = data.email || 'Not provided';
                document.getElementById('modalDoctorPhone').querySelector('span').textContent = data.phone || 'Not provided';
                
                // Update status badge in header
                const statusBadge = document.getElementById('modalDoctorStatus');
                const statusDot = statusBadge.querySelector('div');
                statusDot.className = `w-2 h-2 rounded-full bg-${data.status_color}-500`;
                statusBadge.querySelector('span').textContent = data.status;
                
                // Update tags
                const tagsContainer = document.getElementById('modalDoctorTags');
                tagsContainer.innerHTML = '';
                
                if (data.tags && data.tags.length > 0) {
                    data.tags.forEach(tag => {
                        const tagElem = document.createElement('span');
                        tagElem.className = `inline-block bg-blue-100 text-blue-800 px-3 py-1 rounded-full text-sm`;
                        tagElem.textContent = tag;
                        tagsContainer.appendChild(tagElem);
                    });
                }
                
                // Update education
                const educationList = document.getElementById('modalDoctorEducation');
                educationList.innerHTML = '';
                
                if (data.education && data.education.length > 0) {
                    data.education.forEach(edu => {
                        const eduItem = document.createElement('li');
                        eduItem.className = 'flex items-start gap-2';
                        eduItem.innerHTML = `
                            <div class="text-blue-500 mt-1">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <span>${edu}</span>
                        `;
                        educationList.appendChild(eduItem);
                    });
                }
                
                // Update reviews
                const reviewsList = document.getElementById('modalDoctorReviewsList');
                reviewsList.innerHTML = '';
                
                if (data.reviews && data.reviews.length > 0) {
                    data.reviews.forEach(review => {
                        const stars = '★'.repeat(review.rating) + '☆'.repeat(5 - review.rating);
                        const reviewItem = document.createElement('div');
                        reviewItem.className = 'bg-slate-50 rounded-lg p-4 border border-slate-100';
                        reviewItem.innerHTML = `
                            <div class="flex justify-between items-center mb-2">
                                <div class="font-medium text-slate-900">${review.name}</div>
                                <div class="text-xs text-slate-500">${review.date}</div>
                            </div>
                            <div class="text-amber-400 mb-2">${stars}</div>
                            <p class="text-slate-600 text-sm">${review.content}</p>
                        `;
                        reviewsList.appendChild(reviewItem);
                    });
                }
                
                // Update booking section based on therapist status
                const bookingSection = document.getElementById('bookingSection');
                bookingSection.innerHTML = '';
                
                <?php if(isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'patient'): ?>
                // For logged-in patients, show booking or unavailable message based on status
                if (data.status === 'Available') {
                    bookingSection.innerHTML = `
                        <h3 class="font-semibold text-center text-slate-900 mb-4">Schedule an Appointment</h3>
                        
                        <!-- Fee information -->
                        <div class="mb-4 text-center">
                            <span class="text-2xl font-bold text-blue-600">₱${parseFloat(data.fee).toLocaleString()}</span>
                            <span class="text-slate-500 text-sm"> / session</span>
                        </div>
                        
                        <!-- Hidden input for therapist_id to be used in redirection -->
                        <input type="hidden" id="therapist_id" value="${therapistId}">
                        
                        <div class="text-center py-4">
                            <p class="text-slate-600 mb-6">Click below to book an appointment with this therapist</p>
                            
                            <a href="javascript:redirectToBooking();" class="w-full inline-block bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-4 rounded-lg transition-all hover:-translate-y-1 shadow-md hover:shadow-lg shadow-blue-600/20 text-center">
                                Book Appointment
                            </a>
                        </div>
                        
                        <p class="text-xs text-slate-500 mt-3 text-center">By booking, you agree to our appointment policies</p>
                    `;
                } else {
                    // Therapist is busy, show unavailable message
                    bookingSection.innerHTML = `
                        <div class="text-center py-6">
                            <div class="mb-4 flex justify-center">
                                <div class="bg-red-100 p-3 rounded-full">
                                    <i class="fas fa-calendar-times text-red-600 text-xl"></i>
                                </div>
                            </div>
                            <h3 class="font-semibold text-slate-900 mb-2">Currently Unavailable</h3>
                            <p class="text-slate-600 mb-6">This therapist is currently busy and not accepting new appointments.</p>
                            <div class="mt-4 p-3 bg-amber-50 rounded-lg border border-amber-100">
                                <p class="text-sm text-amber-800">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    You can check back later or explore other available therapists.
                                </p>
                            </div>
                        </div>
                    `;
                }
                <?php else: ?>
                // For non-logged in users (or non-patients), show login prompt
                bookingSection.innerHTML = `
                    <div class="text-center py-6">
                        <div class="mb-4 flex justify-center">
                            <div class="bg-blue-100 p-3 rounded-full">
                                <i class="fas fa-lock text-blue-600 text-xl"></i>
                            </div>
                        </div>
                        <h3 class="font-semibold text-slate-900 mb-2">Login Required</h3>
                        <p class="text-slate-600 mb-6">Please sign in to schedule an appointment with this therapist</p>
                        <a href="/TheraCare/authentication/login.php" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-6 rounded-lg transition-all hover:-translate-y-1 shadow-md hover:shadow-lg shadow-blue-600/20 text-center">
                            Book Appointment
                        </a>
                        <p class="mt-4 text-sm text-slate-500">
                            Don't have an account? <a href="/TheraCare/authentication/signup.php" class="text-blue-600 hover:underline">Register</a>
                        </p>
                    </div>
                `;
                <?php endif; ?>
            }
            
            // Show the modal
            document.getElementById('doctorModal').classList.remove('hidden');
        }
    </script>

    <?php
    // Close database connection
    $conn->close();
    ?>
</body>
</html>