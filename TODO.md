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
in expecte dpayment percentage by pass coniditon for certain students according to status or something  (done) 

make excepetec payment percnetage and student active as middleware  (done) 

test e assign student after chnagig class for the same year or section 

add student traction logic the one from store to update all the cases (done)

in student feed acccept subject id and staff id and for the questions make it table for the razem and those status create enum class and for the result store it in a table quesiton_id their status_value id and store 
deparmtne and school id (done) 
