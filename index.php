<?php
session_start();
if (isset($_SESSION['email'])) {
    // Redirect based on role
    if ($_SESSION['role'] == 'faculty') {
        header("Location: faculty_dashboard.php");
    } elseif ($_SESSION['role'] == 'student') {
        header("Location: student_dashboard.php");
    } elseif ($_SESSION['role'] == 'faculty_intern') {
        header("Location: faculty_intern_dashboard.php");
    }
    exit();
}

// Get errors from session
$login_error = $_SESSION['login_error'] ?? '';
$register_error = $_SESSION['register_error'] ?? '';
$active_form = $_SESSION['active_form'] ?? 'login';

// Clear session errors
unset($_SESSION['login_error'], $_SESSION['register_error'], $_SESSION['active_form']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduAttend - Academic Management System</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-tabs">
                <button class="auth-tab <?= $active_form == 'login' ? 'active' : '' ?>" onclick="showForm('login')">
                    <i class="fas fa-sign-in-alt"></i> Login
                </button>
                <button class="auth-tab <?= $active_form == 'register' ? 'active' : '' ?>" onclick="showForm('register')">
                    <i class="fas fa-user-plus"></i> Register
                </button>
            </div>
            
            <!-- Login Form -->
            <div class="auth-content">
                <div id="login-form" class="auth-form <?= $active_form == 'login' ? 'active' : '' ?>">
                    <h2>Welcome Back</h2>
                    
                    <?php if ($login_error): ?>
                    <div style="background: rgba(247, 37, 133, 0.1); color: var(--danger); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($login_error) ?>
                    </div>
                    <?php endif; ?>
                    
                    <form action="login_register.php" method="POST">
                        <div class="form-group">
                            <label for="login-email" class="form-label">
                                <i class="fas fa-envelope"></i> Email Address
                            </label>
                            <input type="email" id="login-email" name="email" class="form-control" placeholder="Enter your email" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="login-password" class="form-label">
                                <i class="fas fa-lock"></i> Password
                            </label>
                            <input type="password" id="login-password" name="password" class="form-control" placeholder="Enter your password" required>
                        </div>
                        
                        <button type="submit" name="login" class="btn btn-primary" style="width: 100%;">
                            <i class="fas fa-sign-in-alt"></i> Login
                        </button>
                    </form>
                    
                    <p style="text-align: center; margin-top: 1.5rem; color: var(--gray); font-size: 0.9rem;">
                        Don't have an account? 
                        <a href="#" onclick="showForm('register')" style="color: var(--primary); text-decoration: none; font-weight: 500;">
                            Register here
                        </a>
                    </p>
                </div>
                
                <!-- Register Form -->
                <div id="register-form" class="auth-form <?= $active_form == 'register' ? 'active' : '' ?>">
                    <h2>Create Account</h2>
                    
                    <?php if ($register_error): ?>
                    <div style="background: rgba(247, 37, 133, 0.1); color: var(--danger); padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem;">
                        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($register_error) ?>
                    </div>
                    <?php endif; ?>
                    
                    <form action="login_register.php" method="POST">
                        <div class="form-group">
                            <label for="register-name" class="form-label">
                                <i class="fas fa-user"></i> Full Name
                            </label>
                            <input type="text" id="register-name" name="name" class="form-control" placeholder="Enter your full name" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="register-email" class="form-label">
                                <i class="fas fa-envelope"></i> Email Address
                            </label>
                            <input type="email" id="register-email" name="email" class="form-control" placeholder="Enter your email" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="register-password" class="form-label">
                                <i class="fas fa-lock"></i> Password
                            </label>
                            <input type="password" id="register-password" name="password" class="form-control" placeholder="Create a password" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="register-role" class="form-label">
                                <i class="fas fa-user-tag"></i> Role
                            </label>
                            <select id="register-role" name="role" class="form-control" required>
                                <option value="">Select your role</option>
                                <option value="student">Student</option>
                                <option value="faculty">Faculty</option>
                                <option value="faculty_intern">Faculty Intern</option>
                            </select>
                        </div>
                        
                        <button type="submit" name="Register" class="btn btn-primary" style="width: 100%;">
                            <i class="fas fa-user-plus"></i> Create Account
                        </button>
                    </form>
                    
                    <p style="text-align: center; margin-top: 1.5rem; color: var(--gray); font-size: 0.9rem;">
                        Already have an account? 
                        <a href="#" onclick="showForm('login')" style="color: var(--primary); text-decoration: none; font-weight: 500;">
                            Login here
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
    function showForm(formId) {
        // Update tabs
        document.querySelectorAll('.auth-tab').forEach(tab => tab.classList.remove('active'));
        document.querySelectorAll('.auth-form').forEach(form => form.classList.remove('active'));
        
        // Activate selected tab and form
        if (formId === 'login') {
            document.querySelector('.auth-tab:nth-child(1)').classList.add('active');
            document.getElementById('login-form').classList.add('active');
        } else {
            document.querySelector('.auth-tab:nth-child(2)').classList.add('active');
            document.getElementById('register-form').classList.add('active');
        }
    }
    
    // Set initial form based on PHP
    document.addEventListener('DOMContentLoaded', function() {
        showForm('<?= $active_form ?>');
    });
    </script>
</body>
</html>