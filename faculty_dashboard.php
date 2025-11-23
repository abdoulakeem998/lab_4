<?php
session_start();
if (!isset($_SESSION['email']) || $_SESSION['role'] != 'faculty') {
    header("Location: index.php");
    exit();
}

include_once 'config.php';

// Get faculty ID
$stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ?");
$stmt->bind_param("s", $_SESSION['email']);
$stmt->execute();
$result = $stmt->get_result();
$faculty = $result->fetch_assoc();
$faculty_id = $faculty['id'];
$faculty_name = $faculty['name'];

// Handle course creation
if (isset($_POST['create_course'])) {
    $course_name = trim($_POST['course_name']);
    $course_code = trim($_POST['course_code']);
    $description = trim($_POST['description']);
    
    // Validate input
    if (!empty($course_name) && !empty($course_code)) {
        // Check if course code already exists
        $check_stmt = $conn->prepare("SELECT id FROM courses WHERE course_code = ?");
        $check_stmt->bind_param("s", $course_code);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $course_error = "Course code already exists!";
        } else {
            // Insert course
            $stmt = $conn->prepare("INSERT INTO courses (faculty_id, course_name, course_code, description) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $faculty_id, $course_name, $course_code, $description);
            if ($stmt->execute()) {
                $course_success = "Course created successfully!";
            } else {
                $course_error = "Error creating course!";
            }
        }
    }
}

// Handle enrollment requests
if (isset($_POST['approve_enrollment'])) {
    $enrollment_id = $_POST['enrollment_id'];
    $stmt = $conn->prepare("UPDATE enrollments SET status = 'approved' WHERE id = ?");
    $stmt->bind_param("i", $enrollment_id);
    $stmt->execute();
}

if (isset($_POST['reject_enrollment'])) {
    $enrollment_id = $_POST['enrollment_id'];
    $stmt = $conn->prepare("UPDATE enrollments SET status = 'rejected' WHERE id = ?");
    $stmt->bind_param("i", $enrollment_id);
    $stmt->execute();
}


$courses_stmt = $conn->prepare("SELECT * FROM courses WHERE faculty_id = ? ORDER BY created_at DESC");
$courses_stmt->bind_param("i", $faculty_id);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result();


$enrollments_stmt = $conn->prepare("
    SELECT e.*, u.name as student_name, u.email as student_email, c.course_name, c.course_code 
    FROM enrollments e 
    JOIN users u ON e.student_id = u.id 
    JOIN courses c ON e.course_id = c.id 
    WHERE c.faculty_id = ? AND e.status = 'pending'
    ORDER BY e.requested_at DESC
");
$enrollments_stmt->bind_param("i", $faculty_id);
$enrollments_stmt->execute();
$enrollments_result = $enrollments_stmt->get_result();


$approved_enrollments_stmt = $conn->prepare("
    SELECT c.id as course_id, COUNT(e.id) as student_count 
    FROM courses c 
    LEFT JOIN enrollments e ON c.id = e.course_id AND e.status = 'approved' 
    WHERE c.faculty_id = ? 
    GROUP BY c.id
");
$approved_enrollments_stmt->bind_param("i", $faculty_id);
$approved_enrollments_stmt->execute();
$approved_counts = $approved_enrollments_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$student_counts = [];
foreach ($approved_counts as $count) {
    $student_counts[$count['course_id']] = $count['student_count'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Dashboard - Course Management System</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="dashboard-container">
       
        <div class="dashboard-header">
            <div>
                <h1><i class="fas fa-chalkboard-teacher"></i> Faculty Dashboard</h1>
                <p>Welcome back, Professor <?php echo htmlspecialchars($faculty_name); ?>!</p>
            </div>
            <div class="user-info">
                <p><strong><?php echo htmlspecialchars($_SESSION['email']); ?></strong></p>
                <a href="logout.php" class="btn btn-secondary">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>

       
        <div class="section">
            <h2><i class="fas fa-plus-circle"></i> Create New Course</h2>
            <?php if (isset($course_success)): ?>
                <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                    <?php echo $course_success; ?>
                </div>
            <?php endif; ?>
            <?php if (isset($course_error)): ?>
                <div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                    <?php echo $course_error; ?>
                </div>
            <?php endif; ?>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="course_name"><i class="fas fa-book"></i> Course Name</label>
                        <input type="text" id="course_name" name="course_name" placeholder="e.g., Web Technologies" required>
                    </div>
                    <div class="form-group">
                        <label for="course_code"><i class="fas fa-code"></i> Course Code</label>
                        <input type="text" id="course_code" name="course_code" placeholder="e.g., CS341" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="description"><i class="fas fa-file-alt"></i> Course Description</label>
                    <textarea id="description" name="description" placeholder="Describe the course content, objectives, and requirements..."></textarea>
                </div>
                <button type="submit" name="create_course" class="btn btn-primary">
                    <i class="fas fa-save"></i> Create Course
                </button>
            </form>
        </div>

       
        <div class="section">
            <h2><i class="fas fa-book-open"></i> My Courses (<?php echo $courses_result->num_rows; ?>)</h2>
            <div class="course-grid">
                <?php if ($courses_result->num_rows > 0): ?>
                    <?php while($course = $courses_result->fetch_assoc()): ?>
                        <div class="course-card">
                            <h3><?php echo htmlspecialchars($course['course_name']); ?></h3>
                            <div class="course-meta">
                                <span><i class="fas fa-code"></i> <?php echo htmlspecialchars($course['course_code']); ?></span>
                                <span><i class="fas fa-users"></i> <?php echo $student_counts[$course['id']] ?? 0; ?> students</span>
                            </div>
                            <p class="course-description">
                                <?php echo !empty($course['description']) ? htmlspecialchars($course['description']) : 'No description provided.'; ?>
                            </p>
                            <div class="course-meta">
                                <span><i class="fas fa-calendar"></i> Created: <?php echo date('M j, Y', strtotime($course['created_at'])); ?></span>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-book"></i>
                        <h3>No Courses Created Yet</h3>
                        <p>Create your first course to get started!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        
        <div class="section">
            <h2><i class="fas fa-user-plus"></i> Pending Enrollment Requests (<?php echo $enrollments_result->num_rows; ?>)</h2>
            <div class="request-grid">
                <?php if ($enrollments_result->num_rows > 0): ?>
                    <?php while($enrollment = $enrollments_result->fetch_assoc()): ?>
                        <div class="request-card">
                            <h3><?php echo htmlspecialchars($enrollment['student_name']); ?></h3>
                            <div class="request-meta">
                                <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($enrollment['student_email']); ?></span>
                                <span class="status-badge status-pending">Pending</span>
                            </div>
                            <p><strong>Course:</strong> <?php echo htmlspecialchars($enrollment['course_name']); ?> (<?php echo htmlspecialchars($enrollment['course_code']); ?>)</p>
                            <p><strong>Requested:</strong> <?php echo date('M j, Y g:i A', strtotime($enrollment['requested_at'])); ?></p>
                            <div class="btn-group">
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="enrollment_id" value="<?php echo $enrollment['id']; ?>">
                                    <button type="submit" name="approve_enrollment" class="btn btn-success">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                </form>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="enrollment_id" value="<?php echo $enrollment['id']; ?>">
                                    <button type="submit" name="reject_enrollment" class="btn btn-danger">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <h3>No Pending Requests</h3>
                        <p>Student enrollment requests will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>