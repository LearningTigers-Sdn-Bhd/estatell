import { expect, test } from 'vite-plus/test';
import { foldDetail, roomLabelText } from './row-label';

const room = {
    bedId: null,
    label: '301',
    roomNumber: '301',
    roomTypeName: 'Family Suite',
};
const bed = {
    bedId: 7,
    label: 'A',
    roomNumber: 'D1',
    roomTypeName: 'Aquapolis Dorm',
};

test('normal keeps the type under the name', () => {
    expect(roomLabelText(room, 'room_type', 'normal')).toEqual({
        title: '301',
        detail: 'Family Suite',
    });
    expect(roomLabelText(bed, 'room_group', 'normal')).toEqual({
        title: 'Bed A',
        detail: 'D1 · Aquapolis Dorm',
    });
});

test('compact leaves the type out under Group by Room type', () => {
    expect(roomLabelText(room, 'room_type', 'compact')).toEqual({
        title: '301',
        detail: null,
    });
    expect(roomLabelText(bed, 'room_type', 'compact')).toEqual({
        title: 'Bed A',
        detail: null,
    });
    expect(foldDetail('Family Suite', 'room_type', 'compact')).toBeNull();
});

test('compact shows the type, or the dorm for a bed, under other grouping', () => {
    expect(roomLabelText(room, 'room_group', 'compact')).toEqual({
        title: '301',
        detail: 'Family Suite',
    });
    expect(roomLabelText(bed, 'none', 'compact')).toEqual({
        title: 'Bed A',
        detail: 'D1',
    });
    expect(foldDetail('Family Suite', 'none', 'compact')).toBe('Family Suite');
    expect(foldDetail('Family Suite', 'room_type', 'normal')).toBe(
        'Family Suite',
    );
});
