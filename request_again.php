<?php
session_start();
if (!isset($_SESSION['email']) || $_SESSION['role'] != 'student') {
    header("Location: index.php");
    exit();
}

include_once 'config.php';

if (isset($_GET['id'])) {
    $enrollment_id = $_GET['id'];
    
    // Get the enrollment details
    $stmt = $conn->prepare("SELECT * FROM enrollments WHERE id = ? AND student_id = (SELECT id FROM users WHERE email = ?)");
    $stmt->bind_param("is", $enrollment_id, $_SESSION['email']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $enrollment = $result->fetch_assoc();
        
        // Update status back to pending
        $update_stmt = $conn->prepare("UPDATE enrollments SET status = 'pending', requested_at = CURRENT_TIMESTAMP WHERE id = ?");
        $update_stmt->bind_param("i", $enrollment_id);
        $update_stmt->execute();
    }
}

header("Location: student_dashboard.php");
exit();
?>