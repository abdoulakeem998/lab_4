<?php
session_start();
include_once 'config.php';

// Check authentication
if (!isset($_SESSION['email'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Check if session_id is provided
if (!isset($_GET['session_id'])) {
    header("Location: " . ($user_role == 'faculty_intern' ? 'faculty_intern_dashboard.php' : 'index.php'));
    exit();
}

$session_id = intval($_GET['session_id']);

// Get session details with security check
if ($user_role == 'faculty_intern') {
    // FI can only view their own sessions
    $session_stmt = $conn->prepare("
        SELECT s.*, c.course_name, c.course_code, u.name as faculty_intern_name
        FROM attendance_sessions s
        JOIN courses c ON s.course_id = c.id
        JOIN users u ON s.faculty_intern_id = u.id
        WHERE s.id = ? AND s.faculty_intern_id = ?
    ");
    $session_stmt->bind_param("ii", $session_id, $user_id);
} elseif ($user_role == 'faculty') {
    // Faculty can view sessions for their courses
    $session_stmt = $conn->prepare("
        SELECT s.*, c.course_name, c.course_code, u.name as faculty_intern_name
        FROM attendance_sessions s
        JOIN courses c ON s.course_id = c.id
        JOIN users u ON s.faculty_intern_id = u.id
        WHERE s.id = ? AND c.faculty_id = ?
    ");
    $session_stmt->bind_param("ii", $session_id, $user_id);
} else {
    // Students cannot view attendance lists
    header("Location: student_dashboard.php");
    exit();
}

$session_stmt->execute();
$session = $session_stmt->get_result()->fetch_assoc();

if (!$session) {
    header("Location: " . ($user_role == 'faculty_intern' ? 'faculty_intern_dashboard.php' : 'faculty_dashboard.php'));
    exit();
}

// Get attendance list for this session
$attendance_stmt = $conn->prepare("
    SELECT a.*, u.name as student_name, u.email as student_email
    FROM attendances a
    JOIN users u ON a.student_id = u.id
    WHERE a.session_id = ?
    ORDER BY a.attendance_time DESC
");
$attendance_stmt->bind_param("i", $session_id);
$attendance_stmt->execute();
$attendance_result = $attendance_stmt->get_result();

// Get total enrolled students for this course
$enrolled_stmt = $conn->prepare("
    SELECT COUNT(*) as total
    FROM enrollments
    WHERE course_id = ? AND status = 'approved'
");
$enrolled_stmt->bind_param("i", $session['course_id']);
$enrolled_stmt->execute();
$enrolled_total = $enrolled_stmt->get_result()->fetch_assoc()['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance List - EduAttend</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="<?= $user_role == 'faculty_intern' ? 'faculty_intern_dashboard.php' : 'faculty_dashboard.php' ?>" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-<?= $user_role == 'faculty_intern' ? 'user-tie' : 'chalkboard-teacher' ?>"></i>
                </div>
                <span>EduAttend</span>
            </a>
            
            <button class="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>
            
            <ul class="nav-menu">
                <li>
                    <a href="<?= $user_role == 'faculty_intern' ? 'faculty_intern_dashboard.php' : 'faculty_dashboard.php' ?>" class="nav-link">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-container">
        <!-- Header -->
        <div class="dashboard-header">
            <h1>Attendance List</h1>
            <p><?= htmlspecialchars($session['course_name']) ?> (<?= htmlspecialchars($session['course_code']) ?>)</p>
        </div>

        <!-- Session Info -->
        <div class="section-card">
            <div class="section-header">
                <h2>
                    <i class="fas fa-info-circle"></i>
                    Session Information
                </h2>
            </div>
            <div class="section-content">
                <div class="form-grid">
                    <div>
                        <p><strong>Session Code:</strong> <code style="font-size: 1.2rem;"><?= $session['session_code'] ?></code></p>
                        <p><strong>Date:</strong> <?= date('F j, Y', strtotime($session['session_date'])) ?></p>
                        <p><strong>Time:</strong> 
                            <?= date('g:i A', strtotime($session['start_time'])) ?>
                            <?php if ($session['end_time']): ?>
                                - <?= date('g:i A', strtotime($session['end_time'])) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div>
                        <p><strong>Faculty Intern:</strong> <?= htmlspecialchars($session['faculty_intern_name']) ?></p>
                        <p><strong>Status:</strong> 
                            <span class="badge <?= $session['status'] == 'active' ? 'badge-success' : 'badge-info' ?>">
                                <?= ucfirst($session['status']) ?>
                            </span>
                        </p>
                        <p><strong>Attendance:</strong> <?= $attendance_result->num_rows ?> of <?= $enrolled_total ?> students</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attendance List -->
        <div class="section-card">
            <div class="section-header">
                <h2>
                    <i class="fas fa-list-check"></i>
                    Attendance List
                </h2>
                <span class="badge badge-info"><?= $attendance_result->num_rows ?> present</span>
            </div>
            <div class="section-content">
                <?php if ($attendance_result->num_rows > 0): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Student Name</th>
                                <th>Email</th>
                                <th>Attendance Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; ?>
                            <?php while($attendance = $attendance_result->fetch_assoc()): ?>
                            <tr>
                                <td><?= $counter++ ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($attendance['student_name']) ?></strong>
                                </td>
                                <td><?= htmlspecialchars($attendance['student_email']) ?></td>
                                <td>
                                    <?= date('M j, Y g:i A', strtotime($attendance['attendance_time'])) ?>
                                </td>
                                <td>
                                    <span class="badge badge-success">Present</span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <i class="fas fa-user-slash"></i>
                        </div>
                        <h3>No Attendance Recorded</h3>
                        <p>No students have marked attendance for this session yet.</p>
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

    // Print functionality
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.key === 'p') {
            e.preventDefault();
            window.print();
        }
    });
    </script>
</body>
</html>