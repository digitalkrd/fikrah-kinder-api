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


in school unique role for this schoolr emove school keyword in message also for sort validati return sort instead of order (done)

in create subject, homework , semester,mark, notificaton and all other things where selected thing isn   ` equal the department dont allow it  (done)
 
test notification not working when selecting school notification doesn`t return for student on that school

in assign student and staff also add the validation for department

test e assign student after chnagig class for the same year or section 


