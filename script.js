// Ask before deleting anything
document.querySelectorAll('.delete').forEach(function (form) {
    form.onsubmit = function () {
        return confirm('Are you sure you want to delete this?');
    };
});

// Login page: show or hide the password
var show = document.getElementById('show');
if (show) {
    show.onclick = function () {
        document.getElementById('password').type = show.checked ? 'text' : 'password';
    };
}

// AI assistant: the ready-made question buttons
document.querySelectorAll('.ask').forEach(function (button) {
    button.onclick = function () {
        document.getElementById('question').value = button.innerText;
        button.form.submit();
    };
});
