/**
 * Client Login JavaScript - Pure JavaScript
 * Handles login form submission and API communication
 */

document.addEventListener('DOMContentLoaded', function() {
    const loginForm = document.getElementById('login-form');
    const errorDiv = document.getElementById('error-message');
    
    if (loginForm) {
        loginForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            errorDiv.classList.add('d-none');
            
            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            
            try {
                const response = await fetch('../api/client/login.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ username, password })
                });

                const raw = await response.text();
                let data = null;
                try { data = JSON.parse(raw); } catch (e) {}
                
                if (data && data.success) {
                    window.location.href = data.redirect || 'dashboard.html';
                } else {
                    errorDiv.textContent = (data && data.error) ? data.error : 'Login failed. Please try again.';
                    errorDiv.classList.remove('d-none');
                }
            } catch (error) {
                errorDiv.textContent = 'An error occurred. Please try again.';
                errorDiv.classList.remove('d-none');
            }
        });
    }
});











