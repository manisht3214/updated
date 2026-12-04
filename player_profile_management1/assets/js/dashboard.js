
document.addEventListener("DOMContentLoaded", function () {

    const chartCanvas = document.getElementById("healthChart");

    if (!chartCanvas) return;

    const values = [
        Number(chartCanvas.dataset.totalSports),
        Number(chartCanvas.dataset.activeSportsmen),
        Number(chartCanvas.dataset.teams),
        Number(chartCanvas.dataset.profiles),
        Number(chartCanvas.dataset.injuredSportsmen)
    ];

    new Chart(chartCanvas, {
        type: "doughnut",

        data: {
            labels: [
                "Total Sports",
                "Active Sportsmen",
                "Teams & Clubs",
                "Sport Profiles",
                "Injured Sportsmen"
            ],

            datasets: [{
                data: values,
                backgroundColor: [
                    "#198754",
                    "#0d6efd",
                    "#0dcaf0",
                    "#ffc107",
                    "#dc3545"
                ],
                borderWidth: 2
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: true,

            plugins: {
                legend: {
                    position: "bottom"
                }
            }
        }
    });

});
