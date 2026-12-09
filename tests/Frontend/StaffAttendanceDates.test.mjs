import assert from "node:assert/strict";
import test from "node:test";
import {
    formatStaffAttendanceDateTime,
    staffAttendanceDateTimeInputValue,
} from "../../resources/js/System/Pages/Organizations/user_attendances/staffAttendanceDate.js";

test("prefills a correction with its Lima day and time after a UTC day boundary", () => {
    const saved = "2026-12-08T03:45:00.000Z";
    assert.equal(staffAttendanceDateTimeInputValue(saved), "2026-12-07T22:45");
    assert.match(formatStaffAttendanceDateTime(saved), /7\/12\/26.*22:45/);
});

test("converts timestamps with an explicit offset and preserves legacy Lima times", () => {
    assert.equal(staffAttendanceDateTimeInputValue("2026-12-08T14:20:00+02:00"), "2026-12-08T07:20");
    assert.equal(staffAttendanceDateTimeInputValue("2026-12-08 07:15:00"), "2026-12-08T07:15");
    assert.match(formatStaffAttendanceDateTime("2026-12-08 07:15:00"), /8\/12\/26.*07:15/);
});

test("an absent or invalid time leaves the correction field empty", () => {
    for(const value of [null, undefined, "", "invalid"]) {
        assert.equal(staffAttendanceDateTimeInputValue(value), "");
        assert.equal(formatStaffAttendanceDateTime(value), "—");
    }
});
