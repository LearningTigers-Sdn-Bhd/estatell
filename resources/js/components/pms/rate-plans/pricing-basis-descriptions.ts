/** What each pricing type sells and prices, for the forms that pick one. */
export const pricingBasisDescriptions: Record<string, string> = {
    per_room:
        'Sells rooms. One price for the room, for the guests it includes.',
    per_guest:
        'Sells rooms. A price for one adult. Extra adults and children add to it.',
    per_bed: 'Sells dorm beds. One price for each bed.',
    package:
        'Sells rooms or beds. One price for the whole stay, set by arrival date.',
    day_use:
        'Sells rooms by the hour on one day, at the front desk only. One price for each number of hours.',
};
