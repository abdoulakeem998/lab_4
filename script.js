function showForm(foemId) {
    document.querySelectorAll(".form").forEach(form => form.classList.remove("active"));
    document.getElementById(foemId).classList.add("active");
}
