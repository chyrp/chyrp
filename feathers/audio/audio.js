// Plays one audio post at a time: starting one pauses the others.
document.addEventListener("play", function(event) {
    var players = document.querySelectorAll("audio.audio_player");

    for (var i = 0; i < players.length; i++)
        if (players[i] !== event.target)
            players[i].pause();
}, true);
