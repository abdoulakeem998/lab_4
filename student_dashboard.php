<?php
session_start();
if (!isset($_SESSION['email']) || $_SESSION['role'] != 'student') {
    header("Location: index.php");
    exit();
}

include_once 'config.php';

// Get student ID
$stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ?");
$stmt->bind_param("s", $_SESSION['email']);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();
$student_id = $student['id'];
$student_name = $student['name'];

// Handle course enrollment request
if (isset($_POST['enroll_course'])) {
    $course_id = $_POST['course_id'];
    
    // Check if already enrolled or pending
    $check_stmt = $conn->prepare("SELECT * FROM enrollments WHERE student_id = ? AND course_id = ?");
    $check_stmt->bind_param("ii", $student_id, $course_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows == 0) {
        $stmt = $conn->prepare("INSERT INTO enrollments (student_id, course_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $student_id, $course_id);
        if ($stmt->execute()) {
            $enroll_success = "Enrollment request sent successfully!";
        } else {
            $enroll_error = "Error requesting enrollment!";
        }
    } else {
        $enroll_error = "You have already requested enrollment for this course!";
    }
}

// Get all available courses (excluding those already enrolled in)
$courses_stmt = $conn->prepare("
    SELECT c.*, u.name as faculty_name 
    FROM courses c 
    JOIN users u ON c.faculty_id = u.id 
    WHERE c.id NOT IN (
        SELECT course_id FROM enrollments WHERE student_id = ? AND status != 'rejected'
    )
    ORDER BY c.created_at DESC
");
$courses_stmt->bind_param("i", $student_id);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result();

// Get student's enrolled courses with status
$enrolled_stmt = $conn->prepare("
    SELECT c.*, e.status, e.requested_at 
    FROM enrollments e 
    JOIN courses c ON e.course_id = c.id 
    WHERE e.student_id = ?
    ORDER BY e.requested_at DESC
");
$enrolled_stmt->bind_param("i", $student_id);
$enrolled_stmt->execute();
$enrolled_result = $enrolled_stmt->get_result();

// Count courses by status
$stats = [
    'approved' => 0,
    'pending' => 0,
    'rejected' => 0,
    'total' => $enrolled_result->num_rows
];

// Reset pointer to count
$enrolled_result->data_seek(0);
while($course = $enrolled_result->fetch_assoc()) {
    $stats[$course['status']]++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Course Management System</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="dashboard-container">
        
        <div class="dashboard-header">
            <div>
                <h1><i class="fas fa-user-graduate"></i> Student Dashboard</h1>
                <p>Welcome back, <?php echo htmlspecialchars($student_name); ?>!</p>
            </div>
            <div class="user-info">
                <p><strong><?php echo htmlspecialchars($_SESSION['email']); ?></strong></p>
                <a href="logout.php" class="btn btn-secondary">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>

        
        <div class="section">
            <h2><i class="fas fa-chart-bar"></i> My Course Overview</h2>
            <div class="course-grid">
                <div class="course-card" style="text-align: center;">
                    <h3 style="font-size: 2.5rem; color: #667eea; margin-bottom: 10px;"><?php echo $stats['total']; ?></h3>
                    <p style="color: #666;">Total Courses</p>
                </div>
                <div class="course-card" style="text-align: center;">
                    <h3 style="font-size: 2.5rem; color: #28a745; margin-bottom: 10px;"><?php echo $stats['approved']; ?></h3>
                    <p style="color: #666;">Approved</p>
                </div>
                <div class="course-card" style="text-align: center;">
                    <h3 style="font-size: 2.5rem; color: #ffc107; margin-bottom: 10px;"><?php echo $stats['pending']; ?></h3>
                    <p style="color: #666;">Pending</p>
                </div>
                <div class="course-card" style="text-align: center;">
                    <h3 style="font-size: 2.5rem; color: #dc3545; margin-bottom: 10px;"><?php echo $stats['rejected']; ?></h3>
                    <p style="color: #666;">Rejected</p>
                </div>
            </div>
        </div>

        
        <div class="section">
            <h2><i class="fas fa-search"></i> Available Courses (<?php echo $courses_result->num_rows; ?>)</h2>
            <?php if (isset($enroll_success)): ?>
                <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                    <?php echo $enroll_success; ?>
                </div>
            <?php endif; ?>
            <?php if (isset($enroll_error)): ?>
                <div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                    <?php echo $enroll_error; ?>
                </div>
            <?php endif; ?>
            <div class="course-grid">
                <?php if ($courses_result->num_rows > 0): ?>
                    <?php while($course = $courses_result->fetch_assoc()): ?>
                        <div class="course-card">
                            <h3><?php echo htmlspecialchars($course['course_name']); ?></h3>
                            <div class="course-meta">
                                <span><i class="fas fa-code"></i> <?php echo htmlspecialchars($course['course_code']); ?></span>
                                <span><i class="fas fa-chalkboard-teacher"></i> Prof. <?php echo htmlspecialchars($course['faculty_name']); ?></span>
                            </div>
                            <p class="course-description">
                                <?php echo !empty($course['description']) ? htmlspecialchars($course['description']) : 'No description provided.'; ?>
                            </p>
                            <div class="course-meta">
                                <span><i class="fas fa-calendar"></i> Created: <?php echo date('M j, Y', strtotime($course['created_at'])); ?></span>
                            </div>
                            <form method="POST" style="margin-top: 15px;">
                                <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                <button type="submit" name="enroll_course" class="btn btn-primary">
                                    <i class="fas fa-user-plus"></i> Request Enrollment
                                </button>
                            </form>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-book"></i>
                        <h3>No Available Courses</h3>
                        <p>All courses are either enrolled or under review.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

         
        <div class="section"> 
            <h2><i class="fas fa-list-alt"></i> My Course Enrollments (<?php echo $stats['total']; ?>)</h2>
            <div class="course-grid">
                <?php if ($enrolled_result->num_rows > 0): ?>
                    <?php $enrolled_result->data_seek(0); // Reset pointer ?>
                    <?php while($enrollment = $enrolled_result->fetch_assoc()): ?>
                        <div class="course-card">
                            <h3><?php echo htmlspecialchars($enrollment['course_name']); ?></h3>
                            <div class="course-meta">
                                <span><i class="fas fa-code"></i> <?php echo htmlspecialchars($enrollment['course_code']); ?></span>
                                <span class="status-badge status-<?php echo $enrollment['status']; ?>">
                                    <?php echo ucfirst($enrollment['status']); ?>
                                </span>
                            </div>
                            <p class="course-description">
                                <?php echo !empty($enrollment['description']) ? htmlspecialchars($enrollment['description']) : 'No description provided.'; ?>
                            </p>
                            <div class="course-meta">
                                <span><i class="fas fa-clock"></i> 
                                    <?php 
                                    if ($enrollment['status'] == 'approved') {
                                        echo 'Approved';
                                    } elseif ($enrollment['status'] == 'rejected') {
                                        echo 'Rejected';
                                    } else {
                                        echo 'Requested';
                                    }
                                    ?>: <?php echo date('M j, Y g:i A', strtotime($enrollment['requested_at'])); ?>
                                </span>
                            </div>
                            <?php if ($enrollment['status'] == 'rejected'): ?>
                                <button class="btn btn-primary" style="margin-top: 10px;" onclick="requestAgain(<?php echo $enrollment['id']; ?>)">
                                    <i class="fas fa-redo"></i> Request Again
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-book"></i>
                        <h3>No Course Enrollments</h3>
                        <p>You haven't enrolled in any courses yet. Browse available courses above!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    function requestAgain(enrollmentId) {
        if (confirm('Are you sure you want to request enrollment again?')) {
            // This would typically be handled via AJAX or a separate PHP script
            // For now, we'll redirect to a script that handles re-requests
            window.location.href = 'request_again.php?id=' + enrollmentId;
        }
    }
    </script>
</body>
</html>