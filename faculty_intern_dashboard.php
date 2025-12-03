<?php
session_start();
include_once 'config.php';

// Check authentication and role
if (!isset($_SESSION['email']) || $_SESSION['role'] != 'faculty_intern') {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['name'];
$user_email = $_SESSION['email'];
$user_role = $_SESSION['role'];

// Get FI statistics
$sessions_stmt = $conn->prepare("
    SELECT COUNT(*) as total,
           SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
           SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
    FROM attendance_sessions 
    WHERE faculty_intern_id = ?
");
$sessions_stmt->bind_param("i", $user_id);
$sessions_stmt->execute();
$sessions_stats = $sessions_stmt->get_result()->fetch_assoc();

$attendance_stmt = $conn->prepare("
    SELECT COUNT(*) as total_attendance
    FROM attendances a
    JOIN attendance_sessions s ON a.session_id = s.id
    WHERE s.faculty_intern_id = ?
");
$attendance_stmt->bind_param("i", $user_id);
$attendance_stmt->execute();
$attendance_stats = $attendance_stmt->get_result()->fetch_assoc();

// Get FI's assigned courses (through sessions)
$courses_stmt = $conn->prepare("
    SELECT DISTINCT c.*, u.name as faculty_name
    FROM courses c
    JOIN attendance_sessions s ON c.id = s.course_id
    JOIN users u ON c.faculty_id = u.id
    WHERE s.faculty_intern_id = ?
    ORDER BY c.course_name
");
$courses_stmt->bind_param("i", $user_id);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result();

// Get active attendance sessions
$active_sessions_stmt = $conn->prepare("
    SELECT s.*, c.course_name, c.course_code, 
           COUNT(a.id) as attendance_count
    FROM attendance_sessions s
    JOIN courses c ON s.course_id = c.id
    LEFT JOIN attendances a ON s.id = a.session_id
    WHERE s.faculty_intern_id = ? AND s.status = 'active'
    GROUP BY s.id
    ORDER BY s.created_at DESC
");
$active_sessions_stmt->bind_param("i", $user_id);
$active_sessions_stmt->execute();
$active_sessions_result = $active_sessions_stmt->get_result();

// Get completed sessions
$completed_sessions_stmt = $conn->prepare("
    SELECT s.*, c.course_name, c.course_code,
           COUNT(a.id) as attendance_count
    FROM attendance_sessions s
    JOIN courses c ON s.course_id = c.id
    LEFT JOIN attendances a ON s.id = a.session_id
    WHERE s.faculty_intern_id = ? AND s.status = 'completed'
    GROUP BY s.id
    ORDER BY s.created_at DESC
");
$completed_sessions_stmt->bind_param("i", $user_id);
$completed_sessions_stmt->execute();
$completed_sessions_result = $completed_sessions_stmt->get_result();

// Handle new attendance session creation
if (isset($_POST['create_session'])) {
    $course_id = $_POST['course_id'];
    $session_code = generateSessionCode();
    
    $stmt = $conn->prepare("
        INSERT INTO attendance_sessions (course_id, faculty_intern_id, session_code, session_date, start_time) 
        VALUES (?, ?, ?, CURDATE(), CURTIME())
    ");
    $stmt->bind_param("iis", $course_id, $user_id, $session_code);
    
    if ($stmt->execute()) {
        $session_success = "Attendance session created successfully!";
        // Refresh stats
        $sessions_stats['total']++;
        $sessions_stats['active']++;
    } else {
        $session_error = "Failed to create session. Please try again.";
    }
}

// Handle session completion
if (isset($_POST['end_session'])) {
    $session_id = $_POST['session_id'];
    
    $stmt = $conn->prepare("UPDATE attendance_sessions SET status = 'completed', end_time = CURTIME() WHERE id = ?");
    $stmt->bind_param("i", $session_id);
    
    if ($stmt->execute()) {
        $end_success = "Session ended successfully!";
        // Refresh stats
        $sessions_stats['active']--;
        $sessions_stats['completed']++;
    }
}

// Function to generate random session code
function generateSessionCode() {
    $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $characters[rand(0, strlen($characters) - 1)];
    }
    return $code;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Intern Dashboard - EduAttend</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="faculty_intern_dashboard.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
                <span>EduAttend</span>
            </a>
            
            <button class="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>
            
            <ul class="nav-menu">
                <li>
                    <a href="faculty_intern_dashboard.php" class="nav-link active">
                        <i class="fas fa-tachometer-alt"></i>
                        Dashboard
                    </a>
                </li>
                <li>
                    <a href="#attendance" class="nav-link">
                        <i class="fas fa-qrcode"></i>
                        Attendance
                    </a>
                </li>
                <li>
                    <a href="#sessions" class="nav-link">
                        <i class="fas fa-history"></i>
                        History
                    </a>
                </li>
                <li>
                    <div class="user-badge">
                        <div class="user-avatar">
                            <?= strtoupper(substr($user_name, 0, 1)) ?>
                        </div>
                        <div class="user-info">
                            <span class="user-name"><?= htmlspecialchars($user_name) ?></span>
                            <span class="user-role">Faculty Intern</span>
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
            <h1>Faculty Intern Dashboard</h1>
            <p>Welcome, <?= htmlspecialchars($user_name) ?>!</p>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-qrcode"></i>
                </div>
                <h3><?= $sessions_stats['total'] ?></h3>
                <p>Total Sessions</p>
            </div>
            
            <div class="stat-card success">
                <div class="stat-icon">
                    <i class="fas fa-play-circle"></i>
                </div>
                <h3><?= $sessions_stats['active'] ?></h3>
                <p>Active Sessions</p>
            </div>
            
            <div class="stat-card warning">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h3><?= $sessions_stats['completed'] ?></h3>
                <p>Completed Sessions</p>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-user-check"></i>
                </div>
                <h3><?= $attendance_stats['total_attendance'] ?></h3>
                <p>Total Attendance</p>
            </div>
        </div>

        <!-- Create Attendance Session -->
        <div class="section-card" id="attendance">
            <div class="section-header">
                <h2>
                    <i class="fas fa-plus-circle"></i>
                    Create Attendance Session
                </h2>
            </div>
            <div class="section-content">
                <?php if (isset($session_success)): ?>
                <div style="background: rgba(76, 201, 240, 0.1); color: var(--success); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-check-circle"></i> <?= $session_success ?>
                </div>
                <?php endif; ?>
                
                <?php if (isset($session_error)): ?>
                <div style="background: rgba(247, 37, 133, 0.1); color: var(--danger); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-exclamation-circle"></i> <?= $session_error ?>
                </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="form-group">
                        <label class="form-label">Select Course</label>
                        <select name="course_id" class="form-control" required>
                            <option value="">-- Choose a course --</option>
                            <?php while($course = $courses_result->fetch_assoc()): ?>
                            <option value="<?= $course['id'] ?>">
                                <?= htmlspecialchars($course['course_name']) ?> (<?= htmlspecialchars($course['course_code']) ?>)
                                - <?= htmlspecialchars($course['faculty_name']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <button type="submit" name="create_session" class="btn btn-primary">
                        <i class="fas fa-play"></i> Start Attendance Session
                    </button>
                </form>
            </div>
        </div>

        <!-- Active Sessions -->
        <div class="section-card">
            <div class="section-header">
                <h2>
                    <i class="fas fa-bolt"></i>
                    Active Attendance Sessions
                </h2>
                <span class="badge badge-success"><?= $active_sessions_result->num_rows ?> active</span>
            </div>
            <div class="section-content">
                <?php if (isset($end_success)): ?>
                <div style="background: rgba(76, 201, 240, 0.1); color: var(--success); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                    <i class="fas fa-check-circle"></i> <?= $end_success ?>
                </div>
                <?php endif; ?>
                
                <?php if ($active_sessions_result->num_rows > 0): ?>
                    <div class="cards-grid">
                        <?php while($session = $active_sessions_result->fetch_assoc()): ?>
                        <div class="card">
                            <div class="card-header">
                                <h3 style="font-size: 1.25rem; margin: 0; color: var(--dark);">
                                    <?= htmlspecialchars($session['course_name']) ?>
                                </h3>
                                <p style="color: var(--gray); margin: 0.25rem 0 0 0; font-size: 0.9rem;">
                                    <?= htmlspecialchars($session['course_code']) ?>
                                </p>
                            </div>
                            <div class="card-body">
                                <!-- Attendance Code Display -->
                                <div class="code-display" style="padding: 1rem; margin: 1rem 0;">
                                    <h3 style="font-size: 0.9rem; margin-bottom: 0.5rem;">ATTENDANCE CODE</h3>
                                    <div class="code-value" style="font-size: 2rem; letter-spacing: 4px;">
                                        <?= $session['session_code'] ?>
                                    </div>
                                    <div class="code-info">
                                        <span><i class="fas fa-calendar"></i> <?= date('M j, Y', strtotime($session['session_date'])) ?></span>
                                        <span><i class="fas fa-clock"></i> Started: <?= date('g:i A', strtotime($session['start_time'])) ?></span>
                                    </div>
                                </div>
                                
                                <p style="color: var(--gray); margin-top: 1rem;">
                                    <i class="fas fa-user-check"></i> 
                                    <?= $session['attendance_count'] ?> students marked attendance
                                </p>
                                
                                <!-- View Attendance Button -->
                                <a href="view_attendance.php?session_id=<?= $session['id'] ?>" class="btn btn-outline btn-sm" style="margin-top: 1rem;">
                                    <i class="fas fa-list"></i> View Attendance List
                                </a>
                            </div>
                            <div class="card-footer">
                                <form method="POST">
                                    <input type="hidden" name="session_id" value="<?= $session['id'] ?>">
                                    <button type="submit" name="end_session" class="btn btn-danger btn-sm">
                                        <i class="fas fa-stop"></i> End Session
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <i class="fas fa-qrcode"></i>
                        </div>
                        <h3>No Active Sessions</h3>
                        <p>Create a new attendance session to get started.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Session History -->
        <div class="section-card" id="sessions">
            <div class="section-header">
                <h2>
                    <i class="fas fa-history"></i>
                    Session History
                </h2>
            </div>
            <div class="section-content">
                <?php if ($completed_sessions_result->num_rows > 0): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Code</th>
                                <th>Date & Time</th>
                                <th>Attendance</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($session = $completed_sessions_result->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($session['course_name']) ?></strong><br>
                                    <small style="color: var(--gray);"><?= htmlspecialchars($session['course_code']) ?></small>
                                </td>
                                <td>
                                    <code style="background: var(--gray-light); padding: 0.25rem 0.5rem; border-radius: 4px;">
                                        <?= $session['session_code'] ?>
                                    </code>
                                </td>
                                <td>
                                    <?= date('M j, Y', strtotime($session['session_date'])) ?><br>
                                    <small style="color: var(--gray);">
                                        <?= date('g:i A', strtotime($session['start_time'])) ?> - 
                                        <?= $session['end_time'] ? date('g:i A', strtotime($session['end_time'])) : 'N/A' ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?= $session['attendance_count'] ?> students</span>
                                </td>
                                <td>
                                    <a href="view_attendance.php?session_id=<?= $session['id'] ?>" class="btn btn-outline btn-sm">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <i class="fas fa-history"></i>
                        </div>
                        <h3>No Session History</h3>
                        <p>Completed sessions will appear here.</p>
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