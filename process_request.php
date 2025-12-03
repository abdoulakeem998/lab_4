<?php
session_start();
include_once 'config.php';

// Check authentication and role
if (!isset($_SESSION['email']) || $_SESSION['role'] != 'faculty') {
    header("Location: index.php");
    exit();
}

if (isset($_POST['enrollment_id']) && isset($_POST['action'])) {
    $enrollment_id = intval($_POST['enrollment_id']);
    $action = $_POST['action'];
    
    // Verify that this enrollment belongs to a course by this faculty
    $check_stmt = $conn->prepare("
        SELECT e.* 
        FROM enrollments e 
        JOIN courses c ON e.course_id = c.id 
        WHERE e.id = ? AND c.faculty_id = ?
    ");
    $check_stmt->bind_param("ii", $enrollment_id, $_SESSION['user_id']);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        // Update enrollment status
        $status = $action == 'approve' ? 'approved' : 'rejected';
        $update_stmt = $conn->prepare("UPDATE enrollments SET status = ? WHERE id = ?");
        $update_stmt->bind_param("si", $status, $enrollment_id);
        $update_stmt->execute();
    }
}

header("Location: faculty_dashboard.php");
exit();
?>