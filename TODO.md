# ✅ Project TODOs

---

run this query for student activity to remove duplicate before pushing 
DELETE FROM student_activities
WHERE id NOT IN (
    SELECT MIN(id)
    FROM student_activities
    GROUP BY student_id, activity_id, school_class_id, subject_id
);
---

when create new department assign it to that staff that creates it (done)

when create school create one shift named morning (done)

for shift_id when its null get the first one according to the user school_id by default (done)
in all get staff exclude super admin (done)

make record page number nullable in database (done)
make relegion id nullable in database (done)
make blood group nullable in database (done)
make birth place nullable in database (done)
make naitonality nullable in database (done)

martial status in staff make nullable in database (done)
blood group in staff make nullable in database (done)

in student feed add assesstment (done) there is dedicated api


test e assign student after chnagig class for the same year or section 


