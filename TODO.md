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

in student fee transaction add start date, end date , staff, department filter (done)

add new page 
filters: start end, end date , department, staff (done)
data staff id , staff name, debt amount, credit amount, collected cash (done)

in dashboar dmake it permisison based

in staff list and student list make it per list new api and add search filter for them (done)


test e assign student after chnagig class for the same year or section 


