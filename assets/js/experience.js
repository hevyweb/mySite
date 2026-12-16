$(document).ready(function(e){
    $('.btn-exp-toggle').click(function(){
        $(this).parents('.timeline-item').find('.exp-collapse').slideToggle();
        $(this).find('.btn-key').toggle();
    });
    
    $('.timeline-item').click(function(e){
        this.scrollIntoView({
            behavior: "smooth",
            block: "start",
        })
        e.stopImmediatePropagation();
    })
});