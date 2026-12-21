(() => {
    const form = document.querySelector('.rental-form');
    const startsOn = form.elements.namedItem('starts_on');
    const endsOn = form.elements.namedItem('ends_on');
    const earliestReturn = endsOn.min;

    const updateReturnMinimum = () => {
        endsOn.min = startsOn.value && !startsOn.validity.rangeUnderflow
            ? startsOn.value
            : earliestReturn;
    };

    updateReturnMinimum();
    startsOn.addEventListener('change', () => {
        updateReturnMinimum();
        if (endsOn.validity.rangeUnderflow) {
            endsOn.value = '';
        }
    });
})();
