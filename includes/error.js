document.querySelector("a.back").addEventListener("click", function(event){
    if (history.length > 1) {
        event.preventDefault();
        history.back();
    }
});
