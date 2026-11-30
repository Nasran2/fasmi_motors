import test from 'node:test';
import assert from 'node:assert/strict';
import { attendanceImportState, attendanceImportSummary } from '../../resources/js/attendanceImport.js';

const calendar = {weekly_closed: ['Friday'], today: '2026-10-29', special_closed: {'2026-10-14': {name: 'Shop maintenance', type: 'Company'}}};

test('missing attendance defaults to absent on working days unless leave is marked, and stays closed on shop closures', () => {
    const working = attendanceImportState('2026-10-13', '', '', calendar);
    assert.equal(working.checked, false);
    assert.equal(working.disabled, false);
    const weekly = attendanceImportState('2026-10-16', '', '', calendar);
    assert.equal(weekly.kind, 'weekly');
    assert.equal(weekly.checked, false);
    assert.equal(weekly.disabled, true);
    const special = attendanceImportState('2026-10-14', '', '', calendar);
    assert.equal(special.kind, 'special');
    assert.equal(special.label, 'Shop maintenance');
    assert.equal(special.checked, false);
});

test('manual leave choices are respected while actual punches and closures stay protected', () => {
    assert.equal(attendanceImportState('2026-10-13', '', '', calendar, false).checked, false);
    assert.equal(attendanceImportState('2026-10-13', '08:00', '', calendar, true).checked, false);
    assert.equal(attendanceImportState('2026-10-13', '', '17:00', calendar).checked, false);
    assert.equal(attendanceImportState('2026-10-14', '', '', calendar, true).checked, false);
});

test('future days are not automatically marked but planned leave can be explicitly checked', () => {
    assert.equal(attendanceImportState('2026-10-31', '', '', calendar).checked, false);
    assert.equal(attendanceImportState('2026-10-31', '', '', calendar, true).checked, true);
});

test('date edits select the current calendar rule and special closures take priority', () => {
    const modified = {...calendar, special_closed: {'2026-10-16': {name: 'Special closure'}}};
    assert.equal(attendanceImportState('2026-10-16', '', '', modified).kind, 'special');
    assert.equal(attendanceImportState('', '', '', calendar).checked, false);
    assert.equal(attendanceImportState('2026-02-31', '', '', calendar).disabled, true);
});


test('empty working-day attendance defaults to absent red row and paid leave shows amber row', () => {
    const paid = attendanceImportState('2026-10-13', '', '', calendar, true);
    assert.equal(paid.colour, 'bg-amber-50');
    assert.equal(paid.note, 'Paid leave · no absence deduction');
    const sourcePaid = attendanceImportState('2026-10-13', '', '', calendar, null, null, true);
    assert.equal(sourcePaid.checked, true);
    assert.equal(sourcePaid.colour, 'bg-amber-50');
    const unpaid = attendanceImportState('2026-10-13', '', '', calendar);
    assert.equal(unpaid.colour, 'bg-rose-50');
    assert.equal(unpaid.note, 'Absent · normal deduction');
    const closed = attendanceImportState('2026-10-16', '', '', calendar);
    assert.equal(closed.colour, 'bg-sky-50');
    assert.equal(closed.note, 'Shop closed · not worked, no extra daily pay');
    const present = attendanceImportState('2026-10-13', '08:00', '17:00', calendar);
    assert.equal(present.colour, 'bg-white');
    assert.equal(present.note, 'Attendance from punches');
});

test('attendanceImportSummary computes live uploaded totals including converted half days, auto punches, holidays, and OT', () => {
    const schedules = {
        default: { start: '08:00:00', end: '17:00:00', late_cutoff: '08:15:00', early_cutoff: '16:00:00', morning_cutoff: '12:00:00', evening_cutoff: '13:00:00', break_minutes: 0 },
        staff: {},
    };
    const rules = {
        enable_ot: true,
        ot_round_method: 'Started interval',
        ot_slab_minutes: 15,
        ot_grace_minutes_after_closing: 0,
        enable_half_day: false,
        enable_late_deduction: true,
        late_deduction_type: 'Half day per occurrences',
        late_occurrences_per_half_day: 3,
        enable_early_leave_deduction: true,
        early_leave_deduction_type: 'Half day per occurrences',
        early_occurrences_per_half_day: 3,
    };
    const stats = attendanceImportSummary([
        { date: '2026-10-12', checkIn: '08:00', checkOut: '17:20', technicianId: '1' }, // on time + OT (30 min = 0.5h)
        { date: '2026-10-13', checkIn: '08:20', checkOut: '17:00', technicianId: '1' }, // late 1
        { date: '2026-10-14', checkIn: '', checkOut: '', technicianId: '1' }, // holiday (special)
        { date: '2026-10-15', checkIn: '08:20', checkOut: '17:00', technicianId: '1' }, // late 2
        { date: '2026-10-16', checkIn: '', checkOut: '', technicianId: '1' }, // weekly closed (Friday)
        { date: '2026-10-17', checkIn: '08:25', checkOut: '15:45', technicianId: '1' }, // late 3 + early 1 -> 1 converted half day
        { date: '2026-10-18', checkIn: '', checkOut: '', technicianId: '1' }, // absent
        { date: '2026-10-19', checkIn: '', checkOut: '', explicitLeave: true, technicianId: '1' }, // paid leave
        { date: '2026-10-20', checkIn: '08:00', checkOut: '17:00', scheduleFilledIn: true, technicianId: '1' }, // auto check-in
        { date: '2026-10-21', checkIn: '08:00', checkOut: '17:00', autoCheckout: true, technicianId: '1' }, // auto checkout
    ], calendar, schedules, rules);

    assert.equal(stats.total, 10);
    assert.equal(stats.present, 6);
    assert.equal(stats.absent, 1);
    assert.equal(stats.paidLeave, 1);
    assert.equal(stats.holidays, 1);
    assert.equal(stats.weeklyClosed, 1);
    assert.equal(stats.late, 3);
    assert.equal(stats.earlyLeave, 1);
    assert.equal(stats.convertedHalfDays, 1);
    assert.equal(stats.halfDays, 1);
    assert.equal(stats.otHours, 0.75);
    assert.equal(stats.autoCheckin, 1);
    assert.equal(stats.autoCheckout, 1);
});
