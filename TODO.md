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
filters: start end, end date , department, staff
data staff id , staff name, debt amount, credit amount, collected cash


test e assign student after chnagig class for the same year or section 


