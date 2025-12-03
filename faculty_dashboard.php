<?php
session_start();
include_once 'config.php';

// Check authentication and role
if (!isset($_SESSION['email']) || $_SESSION['role'] != 'faculty') {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['name'];
$user_email = $_SESSION['email'];
$user_role = $_SESSION['role'];

// Get statistics
$courses_stmt = $conn->prepare("SELECT COUNT(*) as total FROM courses WHERE faculty_id = ?");
$courses_stmt->bind_param("i", $user_id);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result()->fetch_assoc();
$total_courses = $courses_result['total'];

$students_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT e.student_id) as total 
    FROM enrollments e 
    JOIN courses c ON e.course_id = c.id 
    WHERE c.faculty_id = ? AND e.status = 'approved'
");
$students_stmt->bind_param("i", $user_id);
$students_stmt->execute();
$students_result = $students_stmt->get_result()->fetch_assoc();
$total_students = $students_result['total'];

$pending_stmt = $conn->prepare("
    SELECT COUNT(*) as total 
    FROM enrollments e 
    JOIN courses c ON e.course_id = c.id 
    WHERE c.faculty_id = ? AND e.status = 'pending'
");
$pending_stmt->bind_param("i", $user_id);
$pending_stmt->execute();
$pending_result = $pending_stmt->get_result()->fetch_assoc();
$pending_requests = $pending_result['total'];

// Handle course creation
if (isset($_POST['create_course'])) {
    $course_name = trim($_POST['course_name']);
    $course_code = trim($_POST['course_code']);
    $description = trim($_POST['description']);

    // Validate and create course
    if (!empty($course_name) && !empty($course_code)) {
        $check_stmt = $conn->prepare("SELECT id FROM courses WHERE course_code = ?");
        $check_stmt->bind_param("s", $course_code);
        $check_stmt->execute();
        
        if ($check_stmt->get_result()->num_rows > 0) {
            $course_error = "Course code already exists!";
        } else {
            $stmt = $conn->prepare("INSERT INTO courses (faculty_id, course_name, course_code, description) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $user_id, $course_name, $course_code, $description);
            if ($stmt->execute()) {
                $course_success = "Course created successfully!";
                // Refresh statistics
                $total_courses++;
            }
        }
    }
}

// Get faculty's courses
$my_courses_stmt = $conn->prepare("
    SELECT c.*, 
           COUNT(DISTINCT e.id) as enrolled_students,
           COUNT(DISTINCT CASE WHEN e.status = 'pending' THEN e.id END) as pending_requests
    FROM courses c 
    LEFT JOIN enrollments e ON c.id = e.course_id 
    WHERE c.faculty_id = ? 
    GROUP BY c.id 
    ORDER BY c.created_at DESC
");
$my_courses_stmt->bind_param("i", $user_id);
$my_courses_stmt->execute();
$my_courses_result = $my_courses_stmt->get_result();

// Get pending enrollment requests
$requests_stmt = $conn->prepare("
    SELECT e.*, u.name as student_name, u.email as student_email, 
           c.course_name, c.course_code, c.id as course_id
    FROM enrollments e 
    JOIN users u ON e.student_id = u.id 
    JOIN courses c ON e.course_id = c.id 
    WHERE c.faculty_id = ? AND e.status = 'pending'
    ORDER BY e.requested_at DESC
");
$requests_stmt->bind_param("i", $user_id);
$requests_stmt->execute();
$requests_result = $requests_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Dashboard - EduAttend</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="faculty_dashboard.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <span>EduAttend</span>
            </a>
            
            <button class="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>
            
            <ul class="nav-menu">
                <li>
                    <a href="faculty_dashboard.php" class="nav-link active">
                        <i class="fas fa-tachometer-alt"></i>
                        Dashboard
                    </a>
                </li>
                <li>
                    <a href="#courses" class="nav-link">
                        <i class="fas fa-book"></i>
                        Courses
                    </a>
                </li>
                <li>
                    <a href="#requests" class="nav-link">
                        <i class="fas fa-user-plus"></i>
                        Requests
                        <?php if ($pending_requests > 0): ?>
                            <span class="badge badge-danger" style="margin-left: 5px;"><?= $pending_requests ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <div class="user-badge">
                        <div class="user-avatar">
                            <?= strtoupper(substr($user_name, 0, 1)) ?>
                        </div>
                        <div class="user-info">
                            <span class="user-name"><?= htmlspecialchars($user_name) ?></span>
                            <span class="user-role">Faculty</span>
                        </div>
                    </div>
                </li>
                <li>
                    <a href="logout.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i>
                        Logout
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-container">
        <!-- Header -->
        <div class="dashboard-header">
            <h1>Faculty Dashboard</h1>
            <p>Welcome back, Professor <?= htmlspecialchars($user_name) ?>!</p>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-book-open"></i>
                </div>
                <h3><?= $total_courses ?></h3>
                <p>Total Courses</p>
            </div>
            
            <div class="stat-card success">
                <div class="stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <h3><?= $total_students ?></h3>
                <p>Total Students</p>
            </div>
            
            <div class="stat-card warning">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <h3><?= $pending_requests ?></h3>
                <p>Pending Requests</p>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar"></i>
                </div>
                <h3><?= date('M Y') ?></h3>
                <p>Current Period</p>
            </div>
        </div>

        <!-- Create Course Section -->
        <div class="section-card" id="create-course">
            <div class="section-header">
                <h2>
                    <i class="fas fa-plus-circle"></i>
                    Create New Course
                </h2>
            </div>
            <div class="section-content">
                <?php if (isset($course_success)): ?>
                <div style="background: rgba(76, 201, 240, 0.1); color: var(--success); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-check-circle"></i> <?= $course_success ?>
                </div>
                <?php endif; ?>
                
                <?php if (isset($course_error)): ?>
                <div style="background: rgba(247, 37, 133, 0.1); color: var(--danger); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-exclamation-circle"></i> <?= $course_error ?>
                </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Course Name</label>
                            <input type="text" name="course_name" class="form-control" placeholder="e.g., Web Technologies" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Course Code</label>
                            <input type="text" name="course_code" class="form-control" placeholder="e.g., CS341" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Course Description</label>
                        <textarea name="description" class="form-control" placeholder="Describe the course content, objectives, and requirements..." rows="3"></textarea>
                    </div>
                    
                    <button type="submit" name="create_course" class="btn btn-primary">
                        <i class="fas fa-save"></i> Create Course
                    </button>
                </form>
            </div>
        </div>

        <!-- My Courses Section -->
        <div class="section-card" id="courses">
            <div class="section-header">
                <h2>
                    <i class="fas fa-book-open"></i>
                    My Courses
                </h2>
            </div>
            <div class="section-content">
                <div class="cards-grid">
                    <?php if ($my_courses_result->num_rows > 0): ?>
                        <?php while($course = $my_courses_result->fetch_assoc()): ?>
                        <div class="card">
                            <div class="card-header">
                                <h3 style="font-size: 1.25rem; margin: 0; color: var(--dark);">
                                    <?= htmlspecialchars($course['course_name']) ?>
                                </h3>
                                <p style="color: var(--gray); margin: 0.25rem 0 0 0; font-size: 0.9rem;">
                                    <i class="fas fa-code"></i> <?= htmlspecialchars($course['course_code']) ?>
                                </p>
                            </div>
                            <div class="card-body">
                                <p style="color: var(--gray); line-height: 1.6;">
                                    <?= !empty($course['description']) ? htmlspecialchars($course['description']) : 'No description provided.' ?>
                                </p>
                                <div style="display: flex; gap: 1rem; margin-top: 1rem;">
                                    <span style="font-size: 0.875rem; color: var(--gray);">
                                        <i class="fas fa-users"></i> <?= $course['enrolled_students'] ?> students
                                    </span>
                                    <span style="font-size: 0.875rem; color: var(--warning);">
                                        <i class="fas fa-clock"></i> <?= $course['pending_requests'] ?> pending
                                    </span>
                                </div>
                            </div>
                            <div class="card-footer">
                                <a href="faculty_course_details.php?id=<?= $course['id'] ?>" class="btn btn-outline btn-sm">
                                    <i class="fas fa-eye"></i> View Details
                                </a>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <i class="fas fa-book"></i>
                            </div>
                            <h3>No Courses Created Yet</h3>
                            <p>Create your first course to get started!</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Pending Requests Section -->
        <div class="section-card" id="requests">
            <div class="section-header">
                <h2>
                    <i class="fas fa-user-plus"></i>
                    Pending Enrollment Requests
                </h2>
                <span class="badge badge-warning"><?= $pending_requests ?> pending</span>
            </div>
            <div class="section-content">
                <?php if ($requests_result->num_rows > 0): ?>
                    <div class="cards-grid">
                        <?php while($request = $requests_result->fetch_assoc()): ?>
                        <div class="card">
                            <div class="card-header">
                                <h3 style="font-size: 1.25rem; margin: 0; color: var(--dark);">
                                    <?= htmlspecialchars($request['student_name']) ?>
                                </h3>
                                <p style="color: var(--gray); margin: 0.25rem 0 0 0; font-size: 0.9rem;">
                                    <i class="fas fa-envelope"></i> <?= htmlspecialchars($request['student_email']) ?>
                                </p>
                            </div>
                            <div class="card-body">
                                <p style="color: var(--gray); margin-bottom: 0.5rem;">
                                    <strong>Course:</strong> <?= htmlspecialchars($request['course_name']) ?> (<?= htmlspecialchars($request['course_code']) ?>)
                                </p>
                                <p style="color: var(--gray); font-size: 0.875rem;">
                                    <i class="fas fa-clock"></i> Requested: <?= date('M j, Y g:i A', strtotime($request['requested_at'])) ?>
                                </p>
                            </div>
                            <div class="card-footer">
                                <form method="POST" action="process_request.php" style="display: flex; gap: 0.5rem;">
                                    <input type="hidden" name="enrollment_id" value="<?= $request['id'] ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" class="btn btn-success btn-sm">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    <button type="submit" class="btn btn-danger btn-sm" onclick="this.form.action.value='reject';">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <i class="fas fa-inbox"></i>
                        </div>
                        <h3>No Pending Requests</h3>
                        <p>Student enrollment requests will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    // Mobile menu toggle
    document.querySelector('.mobile-menu-btn').addEventListener('click', function() {
        document.querySelector('.nav-menu').classList.toggle('active');
    });

    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const targetId = this.getAttribute('href');
            if (targetId !== '#') {
                const targetElement = document.querySelector(targetId);
                if (targetElement) {
                    targetElement.scrollIntoView({ behavior: 'smooth' });
                }
            }
        });
    });
    </script>
</body>
</html>