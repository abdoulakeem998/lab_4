<?php
session_start();
include_once 'config.php';

// Check authentication and role
if (!isset($_SESSION['email']) || $_SESSION['role'] != 'student') {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['name'];
$user_email = $_SESSION['email'];
$user_role = $_SESSION['role'];

// Get student statistics
$enrolled_stmt = $conn->prepare("
    SELECT COUNT(*) as total,
           SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
           SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
           SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
    FROM enrollments 
    WHERE student_id = ?
");
$enrolled_stmt->bind_param("i", $user_id);
$enrolled_stmt->execute();
$enrolled_stats = $enrolled_stmt->get_result()->fetch_assoc();

$attendance_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT a.session_id) as sessions_attended
    FROM attendances a
    JOIN attendance_sessions s ON a.session_id = s.id
    WHERE a.student_id = ? AND a.status = 'present'
");
$attendance_stmt->bind_param("i", $user_id);
$attendance_stmt->execute();
$attendance_stats = $attendance_stmt->get_result()->fetch_assoc();

// Get available courses (not enrolled)
$available_courses_stmt = $conn->prepare("
    SELECT c.*, u.name as faculty_name 
    FROM courses c 
    JOIN users u ON c.faculty_id = u.id 
    WHERE c.id NOT IN (
        SELECT course_id FROM enrollments WHERE student_id = ? AND status != 'rejected'
    )
    ORDER BY c.created_at DESC
");
$available_courses_stmt->bind_param("i", $user_id);
$available_courses_stmt->execute();
$available_courses_result = $available_courses_stmt->get_result();

// Get enrolled courses
$enrolled_courses_stmt = $conn->prepare("
    SELECT c.*, e.status, e.requested_at 
    FROM enrollments e 
    JOIN courses c ON e.course_id = c.id 
    WHERE e.student_id = ?
    ORDER BY e.requested_at DESC
");
$enrolled_courses_stmt->bind_param("i", $user_id);
$enrolled_courses_stmt->execute();
$enrolled_courses_result = $enrolled_courses_stmt->get_result();

// Get active attendance sessions for enrolled courses
$active_sessions_stmt = $conn->prepare("
    SELECT s.*, c.course_name, c.course_code, u.name as faculty_intern_name
    FROM attendance_sessions s
    JOIN courses c ON s.course_id = c.id
    JOIN users u ON s.faculty_intern_id = u.id
    WHERE s.status = 'active' 
    AND s.course_id IN (
        SELECT course_id FROM enrollments 
        WHERE student_id = ? AND status = 'approved'
    )
    AND s.id NOT IN (
        SELECT session_id FROM attendances WHERE student_id = ?
    )
    ORDER BY s.created_at DESC
");
$active_sessions_stmt->bind_param("ii", $user_id, $user_id);
$active_sessions_stmt->execute();
$active_sessions_result = $active_sessions_stmt->get_result();

// Handle attendance submission
if (isset($_POST['submit_attendance'])) {
    $session_code = strtoupper(trim($_POST['session_code']));
    
    // Find active session with this code
    $session_stmt = $conn->prepare("
        SELECT s.*, c.course_name 
        FROM attendance_sessions s
        JOIN courses c ON s.course_id = c.id
        WHERE s.session_code = ? AND s.status = 'active'
        AND s.course_id IN (
            SELECT course_id FROM enrollments 
            WHERE student_id = ? AND status = 'approved'
        )
    ");
    $session_stmt->bind_param("si", $session_code, $user_id);
    $session_stmt->execute();
    $session = $session_stmt->get_result()->fetch_assoc();
    
    if ($session) {
        // Check if already attended
        $check_attendance = $conn->prepare("SELECT id FROM attendances WHERE session_id = ? AND student_id = ?");
        $check_attendance->bind_param("ii", $session['id'], $user_id);
        $check_attendance->execute();
        
        if ($check_attendance->get_result()->num_rows == 0) {
            // Mark attendance
            $attendance_stmt = $conn->prepare("INSERT INTO attendances (session_id, student_id) VALUES (?, ?)");
            $attendance_stmt->bind_param("ii", $session['id'], $user_id);
            
            if ($attendance_stmt->execute()) {
                $attendance_success = "Attendance marked successfully for " . htmlspecialchars($session['course_name']) . "!";
            } else {
                $attendance_error = "Failed to mark attendance. Please try again.";
            }
        } else {
            $attendance_error = "You have already marked attendance for this session.";
        }
    } else {
        $attendance_error = "Invalid or expired attendance code.";
    }
}

// Handle course enrollment request
if (isset($_POST['enroll_course'])) {
    $course_id = $_POST['course_id'];
    
    // Check if already enrolled
    $check_stmt = $conn->prepare("SELECT * FROM enrollments WHERE student_id = ? AND course_id = ?");
    $check_stmt->bind_param("ii", $user_id, $course_id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows == 0) {
        $stmt = $conn->prepare("INSERT INTO enrollments (student_id, course_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $user_id, $course_id);
        
        if ($stmt->execute()) {
            $enroll_success = "Enrollment request sent successfully!";
            // Refresh stats
            $enrolled_stats['total']++;
            $enrolled_stats['pending']++;
        }
    } else {
        $enroll_error = "You have already requested enrollment for this course.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - EduAttend</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="student_dashboard.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <span>EduAttend</span>
            </a>
            
            <button class="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>
            
            <ul class="nav-menu">
                <li>
                    <a href="student_dashboard.php" class="nav-link active">
                        <i class="fas fa-tachometer-alt"></i>
                        Dashboard
                    </a>
                </li>
                <li>
                    <a href="#attendance" class="nav-link">
                        <i class="fas fa-qrcode"></i>
                        Mark Attendance
                    </a>
                </li>
                <li>
                    <a href="#courses" class="nav-link">
                        <i class="fas fa-book"></i>
                        Courses
                    </a>
                </li>
                <li>
                    <div class="user-badge">
                        <div class="user-avatar">
                            <?= strtoupper(substr($user_name, 0, 1)) ?>
                        </div>
                        <div class="user-info">
                            <span class="user-name"><?= htmlspecialchars($user_name) ?></span>
                            <span class="user-role">Student</span>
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
            <h1>Student Dashboard</h1>
            <p>Welcome back, <?= htmlspecialchars($user_name) ?>!</p>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-book-open"></i>
                </div>
                <h3><?= $enrolled_stats['total'] ?></h3>
                <p>Total Courses</p>
            </div>
            
            <div class="stat-card success">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h3><?= $enrolled_stats['approved'] ?></h3>
                <p>Approved Courses</p>
            </div>
            
            <div class="stat-card warning">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <h3><?= $enrolled_stats['pending'] ?></h3>
                <p>Pending Requests</p>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <h3><?= $attendance_stats['sessions_attended'] ?></h3>
                <p>Sessions Attended</p>
            </div>
        </div>

        <!-- Mark Attendance Section -->
        <div class="section-card" id="attendance">
            <div class="section-header">
                <h2>
                    <i class="fas fa-qrcode"></i>
                    Mark Attendance
                </h2>
                <span class="badge badge-info"><?= $active_sessions_result->num_rows ?> active sessions</span>
            </div>
            <div class="section-content">
                <?php if (isset($attendance_success)): ?>
                <div style="background: rgba(76, 201, 240, 0.1); color: var(--success); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-check-circle"></i> <?= $attendance_success ?>
                </div>
                <?php endif; ?>
                
                <?php if (isset($attendance_error)): ?>
                <div style="background: rgba(247, 37, 133, 0.1); color: var(--danger); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-exclamation-circle"></i> <?= $attendance_error ?>
                </div>
                <?php endif; ?>
                
                <!-- Active Sessions -->
                <?php if ($active_sessions_result->num_rows > 0): ?>
                    <div style="margin-bottom: 2rem;">
                        <h3 style="font-size: 1.1rem; margin-bottom: 1rem; color: var(--dark);">
                            <i class="fas fa-bolt"></i> Active Attendance Sessions
                        </h3>
                        <div class="cards-grid">
                            <?php while($session = $active_sessions_result->fetch_assoc()): ?>
                            <div class="card">
                                <div class="card-header">
                                    <h4 style="margin: 0; color: var(--dark);"><?= htmlspecialchars($session['course_name']) ?></h4>
                                    <p style="color: var(--gray); margin: 0.25rem 0 0 0; font-size: 0.9rem;">
                                        <?= htmlspecialchars($session['course_code']) ?>
                                    </p>
                                </div>
                                <div class="card-body">
                                    <p style="color: var(--gray); margin-bottom: 0.5rem;">
                                        <i class="fas fa-user-tie"></i> FI: <?= htmlspecialchars($session['faculty_intern_name']) ?>
                                    </p>
                                    <p style="color: var(--gray); font-size: 0.875rem;">
                                        <i class="fas fa-clock"></i> Started: <?= date('g:i A', strtotime($session['start_time'])) ?>
                                    </p>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Attendance Form -->
                <div style="max-width: 500px; margin: 0 auto;">
                    <h3 style="font-size: 1.1rem; margin-bottom: 1rem; color: var(--dark); text-align: center;">
                        Enter Attendance Code
                    </h3>
                    <form method="POST">
                        <div class="form-group">
                            <input type="text" name="session_code" class="form-control code-input" 
                                   placeholder="Enter code" maxlength="6" required
                                   style="text-align: center; font-size: 1.5rem; letter-spacing: 2px;">
                        </div>
                        <button type="submit" name="submit_attendance" class="btn btn-primary" style="width: 100%;">
                            <i class="fas fa-check-circle"></i> Mark Attendance
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Available Courses Section -->
        <div class="section-card" id="courses">
            <div class="section-header">
                <h2>
                    <i class="fas fa-search"></i>
                    Available Courses
                </h2>
            </div>
            <div class="section-content">
                <?php if (isset($enroll_success)): ?>
                <div style="background: rgba(76, 201, 240, 0.1); color: var(--success); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-check-circle"></i> <?= $enroll_success ?>
                </div>
                <?php endif; ?>
                
                <?php if (isset($enroll_error)): ?>
                <div style="background: rgba(247, 37, 133, 0.1); color: var(--danger); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-exclamation-circle"></i> <?= $enroll_error ?>
                </div>
                <?php endif; ?>
                
                <div class="cards-grid">
                    <?php if ($available_courses_result->num_rows > 0): ?>
                        <?php while($course = $available_courses_result->fetch_assoc()): ?>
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
                                <p style="color: var(--gray); margin-top: 0.5rem; font-size: 0.875rem;">
                                    <i class="fas fa-chalkboard-teacher"></i> Professor: <?= htmlspecialchars($course['faculty_name']) ?>
                                </p>
                            </div>
                            <div class="card-footer">
                                <form method="POST">
                                    <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                                    <button type="submit" name="enroll_course" class="btn btn-primary btn-sm">
                                        <i class="fas fa-user-plus"></i> Request Enrollment
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <i class="fas fa-book"></i>
                            </div>
                            <h3>No Available Courses</h3>
                            <p>All courses are either enrolled or under review.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- My Enrollments Section -->
        <div class="section-card">
            <div class="section-header">
                <h2>
                    <i class="fas fa-list"></i>
                    My Course Enrollments
                </h2>
            </div>
            <div class="section-content">
                <div class="cards-grid">
                    <?php if ($enrolled_courses_result->num_rows > 0): ?>
                        <?php while($course = $enrolled_courses_result->fetch_assoc()): ?>
                        <div class="card">
                            <div class="card-header">
                                <h3 style="font-size: 1.25rem; margin: 0; color: var(--dark);">
                                    <?= htmlspecialchars($course['course_name']) ?>
                                </h3>
                                <div style="display: flex; align-items: center; gap: 0.5rem; margin-top: 0.25rem;">
                                    <span style="color: var(--gray); font-size: 0.9rem;">
                                        <i class="fas fa-code"></i> <?= htmlspecialchars($course['course_code']) ?>
                                    </span>
                                    <span class="badge badge-<?= 
                                        $course['status'] == 'approved' ? 'success' : 
                                        ($course['status'] == 'pending' ? 'warning' : 'danger')
                                    ?>">
                                        <?= ucfirst($course['status']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="card-body">
                                <p style="color: var(--gray); line-height: 1.6;">
                                    <?= !empty($course['description']) ? htmlspecialchars($course['description']) : 'No description provided.' ?>
                                </p>
                                <p style="color: var(--gray); margin-top: 0.5rem; font-size: 0.875rem;">
                                    <i class="fas fa-clock"></i> 
                                    <?= $course['status'] == 'approved' ? 'Approved' : 'Requested' ?>: 
                                    <?= date('M j, Y', strtotime($course['requested_at'])) ?>
                                </p>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <i class="fas fa-book"></i>
                            </div>
                            <h3>No Course Enrollments</h3>
                            <p>You haven't enrolled in any courses yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
    // Mobile menu toggle
    document.querySelector('.mobile-menu-btn').addEventListener('click', function() {
        document.querySelector('.nav-menu').classList.toggle('active');
    });

    // Auto-capitalize and limit attendance code input
    const codeInput = document.querySelector('.code-input');
    if (codeInput) {
        codeInput.addEventListener('input', function() {
            this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '').substring(0, 6);
        });
        
        codeInput.addEventListener('focus', function() {
            this.select();
        });
    }

    // Smooth scrolling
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