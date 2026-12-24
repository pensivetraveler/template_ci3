<?php
// Login, signup, logout, find and reset pages and mail (views/web/auth, views/web/myinfo, views/email/find_id.php)
$lang['member'] = [
    'login' => 'Log in',
    'signup' => 'Sign up',
    'signup_submit' => 'Create account',
    'logout' => 'Log out',
    'no_account' => 'No account yet?',
    'has_account' => 'Already have an account?',
    'signup_done' => 'Your account has been created. Please log in.',
    'logout_confirm' => 'Do you want to log out?',
    'myinfo' => 'My account',
    'save' => 'Save',
    'saved' => 'Your changes have been saved.',
    'change_password' => 'Change password',
    'change_password_note' => 'Changing your password logs you out on your other devices.',
    'password_changed' => 'Your password has been changed. Please log in again on your other devices.',
    'current_password' => 'Current password',
    'new_password' => 'New password',
    'wrong_password' => 'The current password is not correct.',
    'withdraw' => 'Delete account',
    'withdraw_confirm' => 'You will no longer be able to log in with this account. Enter your password to continue.',
    'withdraw_done' => 'Your account has been closed. Thank you.',
    'admin_withdraw' => 'Administrator accounts cannot be closed here.',
    'find_id' => 'Find your ID',
    'find_id_note' => 'Enter the details you signed up with and we will email your ID to you.',
    'find_password' => 'Forgot password',
    'find_password_note' => 'Enter the details you signed up with and we will email you a link to set a new password.',
    'send_mail' => 'Send email',
    'find_sent' => 'If an account matches these details, we have sent an email to its registered address. If nothing arrives, check your spam folder and the details you entered, then try again in a moment.',
    'reset_password' => 'Reset password',
    'reset_done' => 'Your password has been changed. Please log in with your new password.',
    'reset_invalid' => 'This link has expired or has already been used. Please request a new one.',
    'mail_find_id' => 'Your account ID',
    'mail_find_id_intro' => 'You asked for the ID of your account. Here it is.',
    'mail_find_id_ignore' => 'If you did not ask for this, you can ignore this email.',
    'home' => 'Go to home',
    'too_many' => 'Too many requests. Please try again in a moment.',
    'failed' => 'Something went wrong. Please try again in a moment.',
    'needs_script' => 'Please enable JavaScript to use this page.',
];

// Hints under fields (form_text in web_form_config)
$lang['form_text'] = [
    'Please Repeat The Password' => 'Please repeat the password.',
    'Please enter at least 4 characters' => 'Please enter at least 4 characters.',
    'Please enter 4 to 15 characters, including letters and numbers' => 'Please enter 4 to 15 characters, including letters and numbers.',
];

// When a member page is denied (web/Common)
$lang['Login Needed'] = 'Please log in to continue.';
$lang['Not Authorized'] = 'You do not have permission to view this page.';
