document.addEventListener('DOMContentLoaded', function () {
    var button = document.getElementById('print-btn');
    if (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    }
});
