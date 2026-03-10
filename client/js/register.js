/**
 * Client Registration JavaScript - Pure JavaScript
 * Handles registration form submission and API communication
 */

document.addEventListener('DOMContentLoaded', function() {
    const registerForm = document.getElementById('register-form');
    const errorDiv = document.getElementById('error-message');
    const successDiv = document.getElementById('success-message');
    const middleInitialInput = document.getElementById('middle_initial');

    if (middleInitialInput) {
        middleInitialInput.addEventListener('input', function () {
            middleInitialInput.value = String(middleInitialInput.value || '')
                .replace(/[^a-zA-Z]/g, '')
                .slice(0, 1)
                .toUpperCase();
        });
    }

    function buildFullName(firstName, lastName, middleInitial) {
        const cleanFirst = String(firstName || '').trim();
        const cleanLast = String(lastName || '').trim();
        const cleanMiddle = String(middleInitial || '').trim();

        if (!cleanFirst || !cleanLast) {
            return '';
        }

        if (cleanMiddle) {
            return `${cleanFirst} ${cleanMiddle.toUpperCase()}. ${cleanLast}`;
        }
        return `${cleanFirst} ${cleanLast}`;
    }
    
    if (registerForm) {
        registerForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            errorDiv.classList.add('d-none');
            successDiv.classList.add('d-none');

            const firstName = document.getElementById('first_name').value;
            const lastName = document.getElementById('last_name').value;
            const middleInitialRaw = document.getElementById('middle_initial').value;
            const middleInitial = String(middleInitialRaw || '').replace(/[^a-zA-Z]/g, '').slice(0, 1);
            const fullName = buildFullName(firstName, lastName, middleInitial);

            if (!fullName) {
                errorDiv.textContent = 'Please enter first name and last name.';
                errorDiv.classList.remove('d-none');
                return;
            }
            
            const formData = {
                username: document.getElementById('username').value,
                password: document.getElementById('password').value,
                name: fullName,
                email: document.getElementById('email').value,
                phone: document.getElementById('phone').value,
                address: document.getElementById('address').value,
                first_name: String(firstName || '').trim(),
                last_name: String(lastName || '').trim(),
                middle_initial: middleInitial
            };
            
            try {
                const response = await fetch('../api/client/register.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(formData)
                });
                
                const data = await response.json();
                
                if (data.success) {
                    successDiv.textContent = data.message || 'Registration successful!';
                    successDiv.classList.remove('d-none');
                    
                    if (data.redirect) {
                        setTimeout(() => {
                            window.location.href = data.redirect;
                        }, 2000);
                    }
                } else {
                    errorDiv.textContent = data.error || 'Registration failed';
                    errorDiv.classList.remove('d-none');
                }
            } catch (error) {
                errorDiv.textContent = 'An error occurred. Please try again.';
                errorDiv.classList.remove('d-none');
            }
        });
    }
});











