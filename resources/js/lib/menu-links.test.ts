import { expect, it } from 'vite-plus/test';
import { menuLinks } from '@/lib/menu-links';
import { changeLog, dashboard, map } from '@/routes';
import { index as groups } from '@/routes/groups';
import { index as lecturers } from '@/routes/lecturers';
import { index as rooms } from '@/routes/rooms';
import { edit as rules } from '@/routes/rules';
import { index as schedules } from '@/routes/schedules';
import { index as terms } from '@/routes/terms';
import { index as travel } from '@/routes/travel';
import { index as users } from '@/routes/users';

it('leads to where these pages really are', () => {
    const pages = {
        changeLog,
        dashboard,
        groups,
        lecturers,
        map,
        rooms,
        rules,
        schedules,
        terms,
        travel,
        users,
    };

    expect(menuLinks).toEqual(
        Object.fromEntries(
            Object.entries(pages).map(([name, page]) => [name, page.url()]),
        ),
    );
});
