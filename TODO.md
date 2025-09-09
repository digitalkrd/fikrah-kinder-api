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

when create new department assign it to that staff that creates it
 


test e assign student after chnagig class for the same year or section 


