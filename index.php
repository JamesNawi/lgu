<?php
session_start();
include "config/database.php";

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user_ratings table exists
$ratings_table_exists = false;
$check_table = $conn->query("SHOW TABLES LIKE 'user_ratings'");
if($check_table && $check_table->num_rows > 0) {
    $ratings_table_exists = true;
}

// Check if role column exists in users table
$role_column_exists = false;
$check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
if($check_column && $check_column->num_rows > 0) {
    $role_column_exists = true;
}

// Get popular courses from database with error handling
if($ratings_table_exists) {
    $popular_query = "SELECT m.*, 
                      COUNT(DISTINCT ulp.user_id) as student_count,
                      COALESCE(AVG(ur.rating), 0) as avg_rating
                      FROM modules m
                      LEFT JOIN lessons l ON m.id = l.module_id
                      LEFT JOIN user_lesson_progress ulp ON l.id = ulp.lesson_id
                      LEFT JOIN user_ratings ur ON m.id = ur.module_id
                      GROUP BY m.id
                      ORDER BY student_count DESC, avg_rating DESC
                      LIMIT 6";
} else {
    // Query without ratings if table doesn't exist
    $popular_query = "SELECT m.*, 
                      COUNT(DISTINCT ulp.user_id) as student_count,
                      0 as avg_rating
                      FROM modules m
                      LEFT JOIN lessons l ON m.id = l.module_id
                      LEFT JOIN user_lesson_progress ulp ON l.id = ulp.lesson_id
                      GROUP BY m.id
                      ORDER BY student_count DESC
                      LIMIT 6";
}

$popular_result = $conn->query($popular_query);

if($popular_result) {
    $popular_modules = $popular_result->fetch_all(MYSQLI_ASSOC);
} else {
    $popular_modules = [];
}

// Get total counts for stats with error handling
$total_courses = 0;
$courses_result = $conn->query("SELECT COUNT(*) as count FROM modules");
if($courses_result) {
    $total_courses = $courses_result->fetch_assoc()['count'];
}

// Get total students - check if role column exists
$total_students = 0;
if($role_column_exists) {
    $students_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'user'");
} else {
    // If no role column, count all users (assuming all are students)
    $students_result = $conn->query("SELECT COUNT(*) as count FROM users");
}
if($students_result) {
    $total_students = $students_result->fetch_assoc()['count'];
}

// Get total instructors
$total_instructors = 0;
$instructors_result = $conn->query("SELECT COUNT(*) as count FROM admins");
if($instructors_result) {
    $total_instructors = $instructors_result->fetch_assoc()['count'];
}

// Default values if no data yet
$total_courses = $total_courses ?: 50; // Default to 50 if no courses
$total_students = $total_students ?: 1000; // Default to 1000 if no students
$total_instructors = $total_instructors ?: 10; // Default to 10 if no instructors

// Debug info (remove in production)
// echo "<!-- Debug: total_courses=$total_courses, total_students=$total_students, total_instructors=$total_instructors -->";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-LMS | Learning Management System</title>
    <link rel="stylesheet" href="css/style.css">
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Additional styles for course cards */
        .courses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 30px;
            margin-top: 40px;
        }
        
        .course-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s;
            position: relative;
        }
        
        .course-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .image-container {
            position: relative;
            overflow: hidden;
            height: 200px;
        }
        
        .course-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s;
        }
        
        .course-card:hover .course-image {
            transform: scale(1.1);
        }
        
        .no-image {
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 4rem;
        }
        
        .course-category {
            position: absolute;
            top: 15px;
            right: 15px;
            background: rgba(255,255,255,0.95);
            color: #667eea;
            padding: 5px 15px;
            border-radius: 25px;
            font-size: 0.8rem;
            font-weight: 600;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            z-index: 2;
        }
        
        .course-info {
            padding: 20px;
        }
        
        .course-info h3 {
            font-size: 1.2rem;
            margin-bottom: 10px;
            color: #333;
        }
        
        .course-info p {
            color: #666;
            font-size: 0.9rem;
            line-height: 1.5;
            margin-bottom: 15px;
            height: 60px;
            overflow: hidden;
        }
        
        .course-meta {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }
        
        .course-difficulty {
            display: inline-block;
            padding: 3px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .difficulty-beginner {
            background: #d4edda;
            color: #155724;
        }
        
        .difficulty-intermediate {
            background: #fff3cd;
            color: #856404;
        }
        
        .difficulty-advanced {
            background: #f8d7da;
            color: #721c24;
        }
        
        .course-duration {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #666;
            font-size: 0.8rem;
        }
        
        .course-duration i {
            color: #667eea;
        }
        
        .course-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }
        
        .course-stats {
            display: flex;
            gap: 15px;
        }
        
        .course-stat {
            display: flex;
            align-items: center;
            gap: 5px;
            color: #666;
            font-size: 0.85rem;
        }
        
        .course-stat i {
            color: #667eea;
        }
        
        .rating {
            color: #ffc107;
        }
        
        .rating i {
            color: #ffc107;
        }
        
        .btn-small {
            background: #667eea;
            color: white;
            padding: 8px 15px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.85rem;
            transition: all 0.3s;
        }
        
        .btn-small:hover {
            background: #5a67d8;
            transform: translateY(-2px);
        }
        
        .section-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .section-header h2 {
            font-size: 2.5rem;
            color: #333;
            margin-bottom: 10px;
        }
        
        .section-header p {
            color: #666;
            font-size: 1.1rem;
        }
        
        .view-all {
            text-align: center;
            margin-top: 40px;
        }
        
        .btn-outline {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 30px;
            border: 2px solid #667eea;
            color: #667eea;
            text-decoration: none;
            border-radius: 30px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-outline:hover {
            background: #667eea;
            color: white;
        }
        
        /* Hero Stats */
        .hero-stats {
            display: flex;
            gap: 40px;
            margin-top: 40px;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #667eea;
            display: block;
        }
        
        .stat-label {
            color: #666;
            font-size: 1rem;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .courses-grid {
                grid-template-columns: 1fr;
            }
            
            .section-header h2 {
                font-size: 2rem;
            }
            
            .hero-stats {
                flex-direction: column;
                gap: 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar">
        <div class="nav-container">
            <div class="logo">
                <a href="index.php">
                    <i class="fas fa-graduation-cap"></i>
                    <span>E-LMS</span>
                </a>
            </div>
            
            <ul class="nav-menu">
                <li><a href="index.php" class="active">Home</a></li>
                <li><a href="courses.php">Courses</a></li>
                <li><a href="about.php">About</a></li>
                <li><a href="contact.php">Contact</a></li>
            </ul>
            
            <div class="nav-buttons">
                <?php
                if(isset($_SESSION['user_id'])) {
                    echo '<a href="user/dashboard.php" class="btn-dashboard">Dashboard</a>';
                    echo '<a href="logout.php" class="btn-logout">Logout</a>';
                } else {
                    echo '<a href="user/login.php" class="btn-login">Login</a>';
                    echo '<a href="user/register.php" class="btn-register">Register</a>';
                }
                ?>
            </div>
            
            <div class="hamburger">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero">
        <div class="hero-container">
            <div class="hero-content">
                <h1>Welcome to E-LMS</h1>
                <h2>Your Gateway to Knowledge</h2>
                <p>Empower your learning journey with our comprehensive online courses. Learn anytime, anywhere with expert instructors.</p>
                
                <?php if(!isset($_SESSION['user_id'])): ?>
                <div class="hero-buttons">
                    <a href="user/register.php" class="btn btn-primary">Get Started</a>
                    <a href="courses.php" class="btn btn-secondary">Browse Courses</a>
                </div>
                <?php else: ?>
                <div class="hero-buttons">
                    <a href="user/dashboard.php" class="btn btn-primary">Go to Dashboard</a>
                </div>
                <?php endif; ?>
                
                
                <div class="hero-stats">
                    <div class="stat-item">
                        <span class="stat-number" data-target="<?php echo $total_courses; ?>">0</span>
                        <span class="stat-label">+ Courses</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number" data-target="<?php echo $total_students; ?>">0</span>
                        <span class="stat-label">+ Students</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number" data-target="<?php echo $total_instructors; ?>">0</span>
                        <span class="stat-label">+ Instructors</span>
                    </div>
                </div>
            </div>
            
            <div class="hero-image">
                <img src="images/hero-image.svg" alt="Learning Illustration" onerror="this.src='https://via.placeholder.com/500x400'">
            </div>
        </div>
    </section>

    <!-- Quick Access Section -->
    <section class="quick-access" style="padding: 40px 0; background: #f8f9fa;">
        <div class="container">
            <div class="section-header">
                <h2>Quick Access</h2>
                <p>Choose your portal</p>
            </div>
            
            <div class="features-grid" style="grid-template-columns: repeat(3, 1fr); max-width: 800px; margin: 0 auto;">
                <div class="feature-card" style="text-align: center;">
                    <div class="feature-icon">
                        <i class="fas fa-user"></i>
                    </div>
                    <h3>User Login</h3>
                    <p>Access your student account</p>
                    <a href="user/login.php" class="btn btn-primary" style="margin-top: 15px;">Login</a>
                </div>
                
                <div class="feature-card" style="text-align: center;">
                    <div class="feature-icon">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <h3>User Register</h3>
                    <p>Create a new account</p>
                    <a href="user/register.php" class="btn btn-primary" style="margin-top: 15px;">Register</a>
                </div>
                
                <div class="feature-card" style="text-align: center;">
                    <div class="feature-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <h3>Admin Login</h3>
                    <p>Administrator access</p>
                    <a href="admin/login.php" class="btn btn-primary" style="margin-top: 15px;">Admin</a>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features">
        <div class="container">
            <div class="section-header">
                <h2>Why Choose Us?</h2>
                <p>Discover the features that make our platform unique</p>
            </div>
            
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-video"></i>
                    </div>
                    <h3>Video Courses</h3>
                    <p>High-quality video lectures from industry experts</p>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h3>Learn at Your Pace</h3>
                    <p>Access course materials 24/7, study whenever you want</p>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-certificate"></i>
                    </div>
                    <h3>Get Certified</h3>
                    <p>Earn certificates upon course completion</p>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <h3>Expert Mentors</h3>
                    <p>Learn from experienced professionals</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Popular Courses Section -->
    <section class="popular-courses">
        <div class="container">
            <div class="section-header">
                <h2>Popular Courses</h2>
                <p>Start learning with our most enrolled courses</p>
            </div>
            
            <div class="courses-grid">
                <?php if(empty($popular_modules)): ?>
                    <!-- Default courses if no modules yet -->
                    <div class="course-card">
                        <div class="image-container">
                            <div class="no-image">
                                <i class="fas fa-laptop-code"></i>
                            </div>
                        </div>
                        <div class="course-info">
                            <h3>Web Development</h3>
                            <p>Learn HTML, CSS, JavaScript and more</p>
                            <div class="course-meta">
                                <span class="course-difficulty difficulty-beginner">Beginner</span>
                                <span class="course-duration"><i class="fas fa-clock"></i> 20 hours</span>
                            </div>
                            <div class="course-footer">
                                <span class="course-stat"><i class="fas fa-users"></i> 150+ students</span>
                                <span class="course-stat rating"><i class="fas fa-star"></i> 4.8</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="course-card">
                        <div class="image-container">
                            <div class="no-image">
                                <i class="fas fa-network-wired"></i>
                            </div>
                        </div>
                        <div class="course-info">
                            <h3>Networking Basics</h3>
                            <p>Understand computer networks and protocols</p>
                            <div class="course-meta">
                                <span class="course-difficulty difficulty-intermediate">Intermediate</span>
                                <span class="course-duration"><i class="fas fa-clock"></i> 15 hours</span>
                            </div>
                            <div class="course-footer">
                                <span class="course-stat"><i class="fas fa-users"></i> 120+ students</span>
                                <span class="course-stat rating"><i class="fas fa-star"></i> 4.7</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="course-card">
                        <div class="image-container">
                            <div class="no-image">
                                <i class="fas fa-database"></i>
                            </div>
                        </div>
                        <div class="course-info">
                            <h3>Database Management</h3>
                            <p>Master SQL and database design</p>
                            <div class="course-meta">
                                <span class="course-difficulty difficulty-advanced">Advanced</span>
                                <span class="course-duration"><i class="fas fa-clock"></i> 25 hours</span>
                            </div>
                            <div class="course-footer">
                                <span class="course-stat"><i class="fas fa-users"></i> 100+ students</span>
                                <span class="course-stat rating"><i class="fas fa-star"></i> 4.9</span>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach($popular_modules as $module): 
                        // Set default image path
                        $image_path = "uploads/modules/default-course.jpg";
                        if(!empty($module['image_path']) && file_exists("../" . $module['image_path'])) {
                            $image_path = "../" . $module['image_path'];
                        }
                    ?>
                        <div class="course-card">
                            <div class="image-container">
                                <?php if($image_path && file_exists($image_path)): ?>
                                    <img src="<?php echo $image_path; ?>" alt="<?php echo htmlspecialchars($module['title']); ?>" class="course-image">
                                <?php else: ?>
                                    <div class="no-image">
                                        <i class="fas fa-<?php 
                                            $icons = [
                                                'networking' => 'network-wired',
                                                'programming' => 'code',
                                                'database' => 'database',
                                                'security' => 'shield-alt',
                                                'webdev' => 'laptop-code',
                                                'mobile' => 'mobile-alt',
                                                'cloud' => 'cloud',
                                                'ai' => 'robot'
                                            ];
                                            echo $icons[$module['category']] ?? 'book';
                                        ?>"></i>
                                    </div>
                                <?php endif; ?>
                                <span class="course-category"><?php echo ucfirst($module['category'] ?? 'Course'); ?></span>
                            </div>
                            <div class="course-info">
                                <h3><?php echo htmlspecialchars($module['title']); ?></h3>
                                <p><?php echo htmlspecialchars(substr($module['description'] ?? '', 0, 100)) . '...'; ?></p>
                                
                                <div class="course-meta">
                                    <span class="course-difficulty difficulty-<?php echo $module['difficulty'] ?? 'beginner'; ?>">
                                        <?php echo ucfirst($module['difficulty'] ?? 'Beginner'); ?>
                                    </span>
                                    <span class="course-duration">
                                        <i class="fas fa-clock"></i> <?php echo $module['duration'] ?? 10; ?> hours
                                    </span>
                                </div>
                                
                                <div class="course-footer">
                                    <div class="course-stats">
                                        <span class="course-stat">
                                            <i class="fas fa-users"></i> <?php echo number_format($module['student_count'] ?? 0); ?>
                                        </span>
                                        <span class="course-stat rating">
                                            <i class="fas fa-star"></i> <?php echo number_format($module['avg_rating'] ?? 4.5, 1); ?>
                                        </span>
                                    </div>
                                    <a href="course_details.php?id=<?php echo $module['id']; ?>" class="btn-small">View Course</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div class="view-all">
                <a href="courses.php" class="btn-outline">
                    View All Courses <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>
    </section>

    <!-- Testimonials Section -->
    <section class="testimonials">
        <div class="container">
            <div class="section-header">
                <h2>What Our Students Say</h2>
                <p>Hear from our successful learners</p>
            </div>
            
            <div class="testimonials-slider">
                <div class="testimonial-card">
                    <div class="testimonial-content">
                        <i class="fas fa-quote-left"></i>
                        <p>The courses are well-structured and easy to follow. I learned so much in just a few months!</p>
                    </div>
                    <div class="testimonial-author">
                        <img src="https://via.placeholder.com/60" alt="Student">
                        <div>
                            <h4>Maria Santos</h4>
                            <p>Web Development Student</p>
                        </div>
                    </div>
                </div>
                
                <div class="testimonial-card">
                    <div class="testimonial-content">
                        <i class="fas fa-quote-left"></i>
                        <p>Great platform for career advancement. The instructors are very knowledgeable and supportive.</p>
                    </div>
                    <div class="testimonial-author">
                        <img src="https://via.placeholder.com/60" alt="Student">
                        <div>
                            <h4>John Reyes</h4>
                            <p>Data Science Student</p>
                        </div>
                    </div>
                </div>
                
                <div class="testimonial-card">
                    <div class="testimonial-content">
                        <i class="fas fa-quote-left"></i>
                        <p>Flexible learning schedule allowed me to balance work and studies. Highly recommended!</p>
                    </div>
                    <div class="testimonial-author">
                        <img src="https://via.placeholder.com/60" alt="Student">
                        <div>
                            <h4>Anna Lopez</h4>
                            <p>Business Analytics Student</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="slider-dots">
                <span class="dot active"></span>
                <span class="dot"></span>
                <span class="dot"></span>
            </div>
        </div>
    </section>

    <!-- Newsletter Section -->
    <section class="newsletter">
        <div class="container">
            <div class="newsletter-content">
                <h2>Stay Updated</h2>
                <p>Subscribe to our newsletter for the latest courses and updates</p>
                
                <form id="newsletter-form" class="newsletter-form">
                    <input type="email" placeholder="Enter your email address" required>
                    <button type="submit" class="btn btn-primary">Subscribe</button>
                </form>
                
                <div id="newsletter-message"></div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-about">
                    <h3>About E-LMS</h3>
                    <p>Empowering learners through quality online education. Join our community of lifelong learners.</p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-linkedin"></i></a>
                        <a href="#"><i class="fab fa-youtube"></i></a>
                    </div>
                </div>
                
                <div class="footer-links">
                    <h3>Quick Links</h3>
                    <ul>
                        <li><a href="about.php">About Us</a></li>
                        <li><a href="courses.php">Courses</a></li>
                        <li><a href="instructors.php">Instructors</a></li>
                        <li><a href="contact.php">Contact</a></li>
                        <li><a href="user/login.php">User Login</a></li>
                        <li><a href="user/register.php">User Register</a></li>
                        <li><a href="admin/login.php">Admin Login</a></li>
                    </ul>
                </div>
                
                <div class="footer-links">
                    <h3>Support</h3>
                    <ul>
                        <li><a href="faq.php">FAQ</a></li>
                        <li><a href="help.php">Help Center</a></li>
                        <li><a href="terms.php">Terms of Service</a></li>
                        <li><a href="privacy.php">Privacy Policy</a></li>
                    </ul>
                </div>
                
                <div class="footer-contact">
                    <h3>Contact Us</h3>
                    <p><i class="fas fa-envelope"></i> support@elms.com</p>
                    <p><i class="fas fa-phone"></i> +63 123 456 7890</p>
                    <p><i class="fas fa-map-marker-alt"></i> Manila, Philippines</p>
                </div>
            </div>
            
            <div class="footer-bottom">
                <p>&copy; 2024 E-LMS. All rights reserved.</p>
                <div style="margin-top: 10px;">
                    <a href="user/login.php" style="color: #999; margin: 0 10px;">User Login</a> |
                    <a href="user/register.php" style="color: #999; margin: 0 10px;">User Register</a> |
                    <a href="admin/login.php" style="color: #999; margin: 0 10px;">Admin Login</a>
                </div>
            </div>
        </div>
    </footer>

    <script src="js/main.js"></script>
    <script>
        // Animated counter for stats
        function animateCounter(element, target) {
            let current = 0;
            const increment = Math.ceil(target / 50);
            const timer = setInterval(() => {
                current += increment;
                if (current >= target) {
                    element.textContent = target;
                    clearInterval(timer);
                } else {
                    element.textContent = current;
                }
            }, 20);
        }

        // Start counter animation when page loads
        document.addEventListener('DOMContentLoaded', function() {
            const statNumbers = document.querySelectorAll('.stat-number');
            statNumbers.forEach(stat => {
                const target = parseInt(stat.getAttribute('data-target'));
                if(target > 0) {
                    animateCounter(stat, target);
                } else {
                    stat.textContent = target;
                }
            });
        });

        // Mobile menu toggle
        const hamburger = document.querySelector('.hamburger');
        const navMenu = document.querySelector('.nav-menu');
        
        if(hamburger) {
            hamburger.addEventListener('click', () => {
                hamburger.classList.toggle('active');
                navMenu.classList.toggle('active');
            });
        }

        // Close mobile menu when clicking a link
        document.querySelectorAll('.nav-menu a').forEach(link => {
            link.addEventListener('click', () => {
                if(hamburger) {
                    hamburger.classList.remove('active');
                    navMenu.classList.remove('active');
                }
            });
        });

        // Newsletter form submission
        const newsletterForm = document.getElementById('newsletter-form');
        if(newsletterForm) {
            newsletterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const email = this.querySelector('input[type="email"]').value;
                const messageDiv = document.getElementById('newsletter-message');
                
                // Here you can add AJAX to save email to database
                messageDiv.innerHTML = '<div style="background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin-top: 10px;">Thank you for subscribing!</div>';
                this.reset();
                
                setTimeout(() => {
                    messageDiv.innerHTML = '';
                }, 3000);
            });
        }
    </script>
</body>
</html> 